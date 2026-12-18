<?php

namespace App\Services;

use App\Enums\MailEncryption;
use App\Enums\OutgoingEmailStatus;
use App\Mail\MailboxMessage;
use App\Models\Attachment;
use App\Models\IncomingEmail;
use App\Models\Mailbox;
use App\Models\OutgoingEmail;
use App\Models\Prompt;
use App\Models\PromptRun;
use App\Models\User;
use App\Repositories\Contracts\IncomingEmailRepository;
use App\Repositories\Contracts\MailboxRepository;
use App\Repositories\Contracts\OutgoingEmailRepository;
use App\Repositories\Contracts\PromptRepository;
use App\Services\Mail\FetchedAttachment;
use App\Services\Mail\FetchedEmail;
use App\Services\Mail\ImapMailFetcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Downloads incoming mail into `incoming_emails`, hands messages to the
 * mailbox's agent to read, deletes messages from the server together with the
 * downloaded copy, records the agent's replies, and sends mail through a
 * mailbox's own SMTP account.
 */
class MailboxService
{
    /**
     * Longest message body put into the agent's prompt; a CLI argument cannot be arbitrarily long.
     */
    private const PROMPT_BODY_LIMIT = 50_000;

    /**
     * Slug of the prompt that hands an incoming message to the mailbox's agent.
     */
    private const PROMPT_SLUG = 'incoming-email';

    /**
     * Slug of its attachment block, used when the message has files.
     */
    private const ATTACHMENTS_PROMPT_SLUG = 'incoming-email-attachments';

    public function __construct(
        private ImapMailFetcher $fetcher,
        private ClaudePromptRunner $runner,
        private AttachmentService $attachments,
        private MailboxRepository $mailboxes,
        private IncomingEmailRepository $incomingEmails,
        private OutgoingEmailRepository $outgoingEmails,
        private PromptRepository $prompts,
        private ProjectService $projects,
    ) {}

    /**
     * Download the messages not yet stored for this mailbox. When the mailbox
     * has automatic reading on, its agent reads every new message right away.
     *
     * @return int The number of newly stored messages.
     */
    public function fetchIncoming(Mailbox $mailbox, int $limit = 100): int
    {
        // Deleted messages no longer show up in max('uid'), so the stored high-water mark wins.
        $lastUid = max((int) $mailbox->last_uid, (int) $mailbox->incomingEmails()->max('uid'));
        $created = [];

        foreach ($this->fetcher->fetch($mailbox, $lastUid, $limit) as $email) {
            $incoming = $this->storeIncoming($mailbox, $email);

            if ($incoming !== null) {
                $created[] = $incoming;
            }

            $lastUid = max($lastUid, $email->uid);
        }

        $mailbox->forceFill(['last_fetched_at' => now(), 'last_uid' => $lastUid ?: null]);
        $this->mailboxes->save($mailbox);

        // Without an agent the messages stay unread for later; a missing project falls back to the system project.
        if ($mailbox->auto_read && $mailbox->canAgentRead()) {
            foreach ($created as $incoming) {
                $this->sendToAgent($incoming);
            }
        }

        return count($created);
    }

    /**
     * Delete a message from the mailbox: the copy on the IMAP server goes first,
     * then the downloaded row with its attachments. The server copy is removed
     * first on purpose — if it cannot be, the message stays here too, so the
     * deletion can be retried instead of silently leaving mail on the server.
     *
     * @throws RuntimeException When the copy on the server could not be deleted.
     */
    public function deleteIncoming(IncomingEmail $incomingEmail): void
    {
        $mailbox = $incomingEmail->mailbox()->firstOrFail();

        $this->fetcher->delete($mailbox, $incomingEmail->uid);

        $this->incomingEmails->delete($incomingEmail);
    }

    /**
     * Empty a mailbox: delete every incoming message from the IMAP server, then
     * drop the downloaded copies with their attachments. The server folder is
     * cleared first — same ordering and reasoning as {@see deleteIncoming()}: if
     * the server cannot be emptied, nothing is deleted here either. Each copy is
     * removed through its model (in chunks, so a large mailbox is not loaded at
     * once) so attachment files and the search index are cleaned up per message.
     *
     * @return int The number of downloaded messages deleted.
     *
     * @throws RuntimeException When the messages on the server could not be deleted.
     */
    public function deleteAllIncoming(Mailbox $mailbox): int
    {
        $this->fetcher->deleteAll($mailbox);

        $deleted = 0;

        $mailbox->incomingEmails()
            ->with('attachments')
            ->chunkById(100, function ($emails) use (&$deleted): void {
                foreach ($emails as $email) {
                    $this->incomingEmails->delete($email);
                    $deleted++;
                }
            });

        return $deleted;
    }

    /**
     * Have the mailbox's agent read the message: queue a prompt run with the
     * message on the mailbox's project and mark the message as read.
     *
     * @throws RuntimeException When the message was already read or the mailbox has no agent (the project falls back to the system project).
     */
    public function sendToAgent(IncomingEmail $incomingEmail, ?User $user = null): PromptRun
    {
        return DB::transaction(function () use ($incomingEmail, $user): PromptRun {
            // Lock the row so a double click cannot hand the same message over twice.
            $locked = $this->incomingEmails->lockForUpdate($incomingEmail->getKey());
            $mailbox = $locked->mailbox()->with(['agent', 'project'])->firstOrFail();

            if ($locked->isRead()) {
                throw new RuntimeException('Ezt a levelet az agent már elolvasta.');
            }

            if ($mailbox->agent === null) {
                throw new RuntimeException('A postafiókhoz előbb állíts be agentet.');
            }

            // A mailbox without its own project hands the message to the agent on
            // the permanent system project (e.g. "create a project" requests land
            // there, where the project manager works).
            $project = $mailbox->project ?? $this->projects->systemProject();

            $run = $this->runner->queueAgent($project, $mailbox->agent, $this->agentPrompt($mailbox, $locked), $user);

            $locked->forceFill(['read_at' => now(), 'prompt_run_id' => $run->id]);
            $this->incomingEmails->save($locked);
            $incomingEmail->setRawAttributes($locked->getAttributes(), true);

            return $run;
        });
    }

    /**
     * The prompt that hands a message to the agent: its headers, attachment files and text.
     *
     * The text lives in the prompts table (see the `PromptSeeder`), so it can be
     * edited without a deploy; this only fills in its placeholders. The `Másolat`
     * header and the attachment block are dropped from the prompt when they come
     * out empty (see {@see Prompt::render()}).
     */
    public function agentPrompt(Mailbox $mailbox, IncomingEmail $incomingEmail): string
    {
        $from = $incomingEmail->from_name !== null && $incomingEmail->from_name !== ''
            ? "{$incomingEmail->from_name} <{$incomingEmail->from_address}>"
            : ($incomingEmail->from_address ?? 'ismeretlen');

        $body = trim((string) ($incomingEmail->body_text ?: strip_tags((string) $incomingEmail->body_html)));

        if (mb_strlen($body) > self::PROMPT_BODY_LIMIT) {
            $body = mb_substr($body, 0, self::PROMPT_BODY_LIMIT)."\n\n[… a levél további része levágva]";
        }

        return $this->prompts->bySlugOrFail(self::PROMPT_SLUG)->render([
            'mailbox_name' => $mailbox->name,
            'mailbox_email' => $mailbox->email,
            'project_name' => $mailbox->project?->name,
            'from' => $from,
            'to' => implode(', ', $incomingEmail->to ?? []) ?: '—',
            'cc' => implode(', ', $incomingEmail->cc ?? []),
            'subject' => $incomingEmail->subject ?: '(nincs tárgy)',
            'received_at' => $incomingEmail->received_at?->toDateTimeString() ?? '—',
            'incoming_email_id' => $incomingEmail->id,
            'attachments' => $this->attachmentsBlock($incomingEmail),
            'body' => $body !== '' ? $body : '(nincs szöveges tartalom)',
        ]);
    }

    /**
     * The attachment block of the agent prompt: one line per stored file, with the
     * attachment id the agent passes on to `create-task` and the absolute path it
     * can read the file from. Empty when the message has no attachments, which
     * drops the block from the prompt.
     */
    private function attachmentsBlock(IncomingEmail $incomingEmail): string
    {
        $attachments = $incomingEmail->attachments()->orderBy('attachments.id')->get();

        if ($attachments->isEmpty()) {
            return '';
        }

        $list = $attachments
            ->map(fn (Attachment $attachment): string => "- #{$attachment->id} {$attachment->filename} ({$attachment->mime_type}): ".$attachment->absolutePath())
            ->implode("\n");

        return $this->prompts->bySlugOrFail(self::ATTACHMENTS_PROMPT_SLUG)->render(['attachment_list' => $list]);
    }

    /**
     * Store one fetched message with its attachment files, unless it is already stored.
     *
     * @return IncomingEmail|null The newly stored message, or null when it was already stored.
     */
    private function storeIncoming(Mailbox $mailbox, FetchedEmail $email): ?IncomingEmail
    {
        // Paths of files written this round, so a rollback can drop the orphans
        // (Storage writes are not part of the database transaction).
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($mailbox, $email, &$storedPaths): ?IncomingEmail {
                $incoming = $mailbox->incomingEmails()->firstOrCreate(
                    ['uid' => $email->uid],
                    [
                        'message_id' => $email->messageId,
                        'from_address' => $email->fromAddress,
                        'from_name' => $email->fromName,
                        'to' => $email->to,
                        'cc' => $email->cc,
                        'subject' => $email->subject,
                        'body_text' => $email->bodyText,
                        'body_html' => $email->bodyHtml,
                        'received_at' => $email->receivedAt,
                    ],
                );

                if (! $incoming->wasRecentlyCreated) {
                    return null;
                }

                // The attachment's project comes from the mailbox; set the relation
                // so storeForEmail need not reload it.
                $incoming->setRelation('mailbox', $mailbox);

                foreach ($email->attachments as $attachment) {
                    $storedPaths[] = $this->storeAttachment($incoming, $attachment)->path;
                }

                return $incoming;
            });
        } catch (Throwable $exception) {
            // The message row was rolled back, so drop any files already written for it.
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }
    }

    private function storeAttachment(IncomingEmail $incoming, FetchedAttachment $attachment): Attachment
    {
        return $this->attachments->storeForEmail(
            $incoming,
            $attachment->filename,
            $attachment->content,
            $attachment->mimeType,
        );
    }

    /**
     * Record the agent's reply to a message, from the mailbox the message arrived in.
     * With automatic replies on it is sent right away; otherwise it waits as a draft.
     *
     * @param  list<int>  $attachmentIds  Ids of existing attachments to send with the reply.
     *
     * @throws RuntimeException When the message has no sender or was already answered.
     */
    public function reply(IncomingEmail $incomingEmail, string $body, array $attachmentIds = [], ?PromptRun $promptRun = null): OutgoingEmail
    {
        $outgoing = DB::transaction(function () use ($incomingEmail, $body, $attachmentIds, $promptRun): OutgoingEmail {
            // Lock the message so two parallel calls cannot both answer it.
            $locked = $this->incomingEmails->lockForUpdate($incomingEmail->getKey());

            if ($locked->from_address === null || $locked->from_address === '') {
                throw new RuntimeException('A levélnek nincs feladója, ezért nem lehet rá válaszolni.');
            }

            if ($locked->replies()->exists()) {
                throw new RuntimeException('Erre a levélre már született válasz.');
            }

            $reply = $locked->replies()->create([
                'mailbox_id' => $locked->mailbox_id,
                'prompt_run_id' => $promptRun?->id,
                'to' => [$locked->from_address],
                'subject' => $this->replySubject($locked->subject),
                'body_text' => $body,
                'in_reply_to' => $locked->message_id,
                'status' => OutgoingEmailStatus::Draft,
            ]);

            if ($attachmentIds !== []) {
                $reply->attachments()->sync(array_values(array_unique($attachmentIds)));
            }

            return $reply;
        });

        if ($outgoing->mailbox->auto_reply) {
            $this->sendOutgoing($outgoing);
        }

        return $outgoing;
    }

    /**
     * Compose a new message from the mailbox: a free-standing outgoing mail (not a
     * reply) with its recipients, subject, body and attached files. With
     * {@see $autoSend} on it is sent right away through the mailbox's SMTP account;
     * otherwise it waits as a draft for approval.
     *
     * @param  list<string>  $to
     * @param  list<int>  $attachmentIds  Ids of existing attachments to send with the message.
     */
    public function compose(
        Mailbox $mailbox,
        array $to,
        string $subject,
        string $body,
        array $attachmentIds = [],
        ?PromptRun $promptRun = null,
        bool $autoSend = false,
    ): OutgoingEmail {
        $outgoing = DB::transaction(function () use ($mailbox, $to, $subject, $body, $attachmentIds, $promptRun): OutgoingEmail {
            $outgoing = $mailbox->outgoingEmails()->create([
                'prompt_run_id' => $promptRun?->id,
                'to' => $to,
                'subject' => $subject,
                'body_text' => $body,
                'status' => OutgoingEmailStatus::Draft,
            ]);

            if ($attachmentIds !== []) {
                $outgoing->attachments()->sync(array_values(array_unique($attachmentIds)));
            }

            return $outgoing;
        });

        if ($autoSend) {
            $this->sendOutgoing($outgoing);
        }

        return $outgoing;
    }

    /**
     * Send a draft (or retry a failed) message through its mailbox's SMTP account.
     * A failed send is recorded on the message instead of being thrown.
     *
     * @throws RuntimeException When the message was already sent.
     */
    public function sendOutgoing(OutgoingEmail $outgoingEmail): OutgoingEmail
    {
        DB::transaction(function () use ($outgoingEmail): void {
            // Lock the row so a double click cannot send the same message twice.
            $locked = $this->outgoingEmails->lockForUpdate($outgoingEmail->getKey());

            if (! $locked->status->isSendable()) {
                throw new RuntimeException('Ez a levél már el lett küldve.');
            }

            $mailbox = $locked->mailbox()->firstOrFail();

            try {
                Mail::mailer($this->registerMailer($mailbox))
                    ->to($locked->to)
                    ->send(new MailboxMessage(
                        $mailbox,
                        $locked->subject,
                        $locked->body_text,
                        inReplyTo: $locked->in_reply_to,
                        files: array_values($locked->attachments()->get()->all()),
                    ));

                $locked->forceFill(['status' => OutgoingEmailStatus::Sent, 'sent_at' => now(), 'error' => null]);
                $this->outgoingEmails->save($locked);
            } catch (Throwable $exception) {
                report($exception);

                $locked->forceFill(['status' => OutgoingEmailStatus::Failed, 'error' => $exception->getMessage()]);
                $this->outgoingEmails->save($locked);
            }

            $outgoingEmail->setRawAttributes($locked->getAttributes(), true);
        });

        return $outgoingEmail;
    }

    /**
     * The subject of a reply: the original one with a single "Re:" prefix.
     */
    private function replySubject(?string $subject): string
    {
        $subject = trim((string) $subject);

        if ($subject === '') {
            return 'Re: (nincs tárgy)';
        }

        $subject = preg_match('/^re:/i', $subject) === 1 ? $subject : "Re: {$subject}";

        // The subject column holds 255 characters.
        return mb_substr($subject, 0, 255);
    }

    /**
     * Send a message from the mailbox's address via its SMTP account.
     *
     * @param  string|list<string>  $to
     */
    public function send(Mailbox $mailbox, string|array $to, string $subject, string $body, bool $isHtml = false): void
    {
        Mail::mailer($this->registerMailer($mailbox))
            ->to($to)
            ->send(new MailboxMessage($mailbox, $subject, $body, $isHtml));
    }

    /**
     * Register (or refresh) a runtime SMTP mailer for the mailbox and return its name.
     */
    private function registerMailer(Mailbox $mailbox): string
    {
        $name = 'mailbox_'.$mailbox->id;

        config(["mail.mailers.{$name}" => [
            'transport' => 'smtp',
            'scheme' => $mailbox->smtp_encryption === MailEncryption::Ssl ? 'smtps' : 'smtp',
            'host' => $mailbox->smtp_host,
            'port' => $mailbox->smtp_port,
            'username' => $mailbox->username,
            'password' => $mailbox->password,
            'require_tls' => $mailbox->smtp_encryption === MailEncryption::Tls,
            'auto_tls' => $mailbox->smtp_encryption !== MailEncryption::None,
            'timeout' => 30,
        ]]);

        // Drop a mailer cached with stale settings (e.g. after the mailbox was edited).
        Mail::purge($name);

        return $name;
    }
}
