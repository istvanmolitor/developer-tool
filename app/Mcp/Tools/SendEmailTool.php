<?php

namespace App\Mcp\Tools;

use App\Enums\OutgoingEmailStatus;
use App\Mcp\Concerns\ResolvesMailAttachments;
use App\Mcp\Servers\MailServer;
use App\Models\Mailbox;
use App\Repositories\Contracts\AttachmentRepository;
use App\Repositories\Contracts\DocumentRepository;
use App\Repositories\Contracts\PromptRunRepository;
use App\Services\AttachmentService;
use App\Services\MailboxService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('send-email')]
#[Title('Új levél küldése')]
#[Description('Új levél küldése egy postafiókból, amely hozzád van rendelve. Csak a hozzád rendelt postafiókból küldhetsz, más postafiókból nem. Csatolhatsz hozzá már létező csatolmányokat (attachment_ids) és a postafiók projektjének dokumentumait is (document_paths). A postafiók beállításától függően a levél azonnal kimegy, vagy piszkozatként jóváhagyásra vár. Ez nem válasz egy beérkezett levélre — arra a reply-email eszköz való.')]
class SendEmailTool extends Tool
{
    use ResolvesMailAttachments;

    public function handle(
        Request $request,
        MailboxService $mailboxes,
        PromptRunRepository $promptRuns,
        AttachmentRepository $attachmentRepository,
        DocumentRepository $documentRepository,
        AttachmentService $attachments,
    ): Response {
        $validated = $request->validate([
            'to' => ['required', 'array', 'min:1'],
            'to.*' => ['email'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:50000'],
            'attachment_ids' => ['nullable', 'array'],
            'attachment_ids.*' => ['integer'],
            'document_paths' => ['nullable', 'array'],
            'document_paths.*' => ['string'],
            'from' => ['nullable', 'string'],
        ]);

        $promptRunId = (int) getenv(MailServer::PROMPT_RUN_ENV);

        if ($promptRunId <= 0) {
            return Response::error('Ez az eszköz csak egy agent-futásból használható.');
        }

        $run = $promptRuns->findWithAgentAndProject($promptRunId);

        if ($run?->agent === null) {
            return Response::error('Ez az agent-futás nem tartozik agenthez, ezért nem küldhetsz levelet.');
        }

        // The mailbox is resolved only from the run's own agent's mailboxes, never
        // from an argument, so an agent can only send from a mailbox assigned to it.
        $mailbox = $this->resolveMailbox($run->agent->mailboxes()->get(), $validated['from'] ?? null);

        if (is_string($mailbox)) {
            return Response::error($mailbox);
        }

        $attachmentIds = $this->resolveMailAttachmentIds(
            $mailbox,
            $validated['attachment_ids'] ?? [],
            $validated['document_paths'] ?? [],
            $attachmentRepository,
            $documentRepository,
            $attachments,
        );

        if (is_string($attachmentIds)) {
            return Response::error($attachmentIds);
        }

        $outgoing = $mailboxes->compose(
            $mailbox,
            $validated['to'],
            $validated['subject'],
            $validated['body'],
            $attachmentIds,
            $run,
            autoSend: $mailbox->auto_reply,
        );

        $recipients = implode(', ', $outgoing->to);

        return match ($outgoing->status) {
            OutgoingEmailStatus::Sent => Response::text("A levél elküldve a(z) {$mailbox->email} címről: {$recipients}."),
            OutgoingEmailStatus::Draft => Response::text('A levél piszkozatként elmentve; egy felhasználó hagyja jóvá a küldését.'),
            OutgoingEmailStatus::Failed => Response::error("A levél elmentve, de a küldés nem sikerült: {$outgoing->error}"),
        };
    }

    /**
     * Pick the mailbox to send from among the agent's own mailboxes. With one
     * mailbox it is used directly; with several the `from` address selects it.
     *
     * @param  Collection<int, Mailbox>  $mailboxes
     * @return Mailbox|string The mailbox, or an error message.
     */
    private function resolveMailbox(Collection $mailboxes, ?string $from): Mailbox|string
    {
        if ($mailboxes->isEmpty()) {
            return 'Nincs hozzád rendelve postafiók, ezért nem küldhetsz levelet.';
        }

        if ($from === null || trim($from) === '') {
            if ($mailboxes->count() > 1) {
                return 'Több postafiók is hozzád van rendelve, add meg a `from` mezőben, melyikből küldesz: '.$mailboxes->pluck('email')->join(', ').'.';
            }

            return $mailboxes->first();
        }

        $match = $mailboxes->first(
            fn (Mailbox $mailbox): bool => strcasecmp($mailbox->email, trim($from)) === 0,
        );

        if ($match === null) {
            return "A(z) „{$from}” nem a hozzád rendelt postafiókok egyike. Csak ezekből küldhetsz: ".$mailboxes->pluck('email')->join(', ').'.';
        }

        return $match;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'to' => $schema->array()
                ->description('A címzettek e-mail címei.')
                ->items($schema->string())
                ->required(),
            'subject' => $schema->string()
                ->description('A levél tárgya.')
                ->required(),
            'body' => $schema->string()
                ->description('A levél szövege (sima szöveg).')
                ->required(),
            'attachment_ids' => $schema->array()
                ->description('Opcionális: a levélhez csatolandó, már létező csatolmányok azonosítói. Az azonosítókat a list-attachments vagy a create-attachment adja. Minden csatolmánynak a postafiók projektjéhez (vagy egyik projekthez sem) kell tartoznia.')
                ->items($schema->integer()),
            'document_paths' => $schema->array()
                ->description('Opcionális: a postafiók projektjének csatolandó dokumentumai, a search-documents által adott path értékükkel (a projekt docs mappáján belüli útvonal). Mindegyik Markdown fájlként kerül a levélbe.')
                ->items($schema->string()),
            'from' => $schema->string()
                ->description('Csak ha több postafiók van hozzád rendelve: annak a postafióknak az e-mail címe, amelyikből küldeni szeretnél.'),
        ];
    }
}
