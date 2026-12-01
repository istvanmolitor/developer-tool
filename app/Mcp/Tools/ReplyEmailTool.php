<?php

namespace App\Mcp\Tools;

use App\Enums\OutgoingEmailStatus;
use App\Mcp\Concerns\ResolvesMailAttachments;
use App\Mcp\Servers\MailServer;
use App\Repositories\Contracts\AttachmentRepository;
use App\Repositories\Contracts\DocumentRepository;
use App\Repositories\Contracts\IncomingEmailRepository;
use App\Services\AttachmentService;
use App\Services\MailboxService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

#[Name('reply-email')]
#[Title('Válasz egy levélre')]
#[Description('Válasz a feldolgozásra kapott levél feladójának, abból a postafiókból, amelybe a levél érkezett. Csatolhatsz hozzá már létező csatolmányokat (attachment_ids) és a postafiók projektjének dokumentumait is (document_paths). Levelenként egyszer használható. A postafiók beállításától függően a válasz azonnal kimegy, vagy piszkozatként jóváhagyásra vár.')]
class ReplyEmailTool extends Tool
{
    use ResolvesMailAttachments;

    public function handle(
        Request $request,
        MailboxService $mailboxes,
        IncomingEmailRepository $incomingEmails,
        AttachmentRepository $attachmentRepository,
        DocumentRepository $documentRepository,
        AttachmentService $attachments,
    ): Response {
        $validated = $request->validate([
            'incoming_email_id' => ['required', 'integer'],
            'body' => ['required', 'string', 'max:50000'],
            'attachment_ids' => ['nullable', 'array'],
            'attachment_ids.*' => ['integer'],
            'document_paths' => ['nullable', 'array'],
            'document_paths.*' => ['string'],
        ]);

        $promptRunId = (int) getenv(MailServer::PROMPT_RUN_ENV);

        if ($promptRunId <= 0) {
            return Response::error('Ez az eszköz csak egy levelet feldolgozó agent-futásból használható.');
        }

        // Only the message handed to this run can be answered, so an agent cannot write from another mailbox.
        $incomingEmail = $incomingEmails->findForPromptRun($validated['incoming_email_id'], $promptRunId);

        if ($incomingEmail === null) {
            return Response::error("A(z) {$validated['incoming_email_id']} azonosítójú levelet nem ebben a futásban kaptad, ezért nem válaszolhatsz rá.");
        }

        // The reply goes from the mailbox the message arrived in, so files are scoped to its project.
        $attachmentIds = $this->resolveMailAttachmentIds(
            $incomingEmail->mailbox,
            $validated['attachment_ids'] ?? [],
            $validated['document_paths'] ?? [],
            $attachmentRepository,
            $documentRepository,
            $attachments,
        );

        if (is_string($attachmentIds)) {
            return Response::error($attachmentIds);
        }

        try {
            $reply = $mailboxes->reply($incomingEmail, $validated['body'], $attachmentIds, $incomingEmail->promptRun);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }

        return match ($reply->status) {
            OutgoingEmailStatus::Sent => Response::text('A válasz elküldve: '.implode(', ', $reply->to).'.'),
            OutgoingEmailStatus::Draft => Response::text('A válasz piszkozatként elmentve; egy felhasználó hagyja jóvá a küldését.'),
            OutgoingEmailStatus::Failed => Response::error("A válasz elmentve, de a küldés nem sikerült: {$reply->error}"),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'incoming_email_id' => $schema->integer()
                ->description('A megválaszolandó levél azonosítója, ahogy a prompt megadta.')
                ->required(),
            'body' => $schema->string()
                ->description('A válasz szövege (sima szöveg). A tárgy és a címzett automatikusan az eredeti levélből jön.')
                ->required(),
            'attachment_ids' => $schema->array()
                ->description('Opcionális: a válaszhoz csatolandó, már létező csatolmányok azonosítói. Az azonosítókat a list-attachments vagy a create-attachment adja. Minden csatolmánynak a postafiók projektjéhez (vagy egyik projekthez sem) kell tartoznia.')
                ->items($schema->integer()),
            'document_paths' => $schema->array()
                ->description('Opcionális: a postafiók projektjének csatolandó dokumentumai, a search-documents által adott path értékükkel (a projekt docs mappáján belüli útvonal). Mindegyik Markdown fájlként kerül a levélbe.')
                ->items($schema->string()),
        ];
    }
}
