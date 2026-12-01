<?php

namespace App\Mcp\Concerns;

use App\Models\Attachment;
use App\Models\Document;
use App\Models\Mailbox;
use App\Repositories\Contracts\AttachmentRepository;
use App\Repositories\Contracts\DocumentRepository;
use App\Services\AttachmentService;

/**
 * Resolves the files an agent wants to send from a mailbox into a single set of
 * attachment ids: existing attachments referenced by id, plus project documents
 * referenced by their path. Each document is materialised into an attachment so
 * it travels the normal mail send path (and persists on a draft). Shared by the
 * send-email and reply-email tools.
 */
trait ResolvesMailAttachments
{
    /**
     * The attachment ids to send with a mailbox message, or an error message
     * string when an id or path does not resolve or belongs to another project.
     *
     * @param  array<int, int>  $attachmentIds  Ids of existing attachments.
     * @param  array<int, string>  $documentPaths  Paths of project documents, as search-documents returns them.
     * @return list<int>|string
     */
    protected function resolveMailAttachmentIds(
        Mailbox $mailbox,
        array $attachmentIds,
        array $documentPaths,
        AttachmentRepository $attachments,
        DocumentRepository $documents,
        AttachmentService $attachmentService,
    ): array|string {
        $attachmentIds = array_values(array_unique($attachmentIds));
        $documentPaths = array_values(array_unique($documentPaths));

        $related = $attachments->byIds($attachmentIds);

        if (count($related) !== count($attachmentIds)) {
            $missing = array_diff($attachmentIds, $related->pluck('id')->all());

            return 'Nincs ilyen azonosítójú csatolmány: '.implode(', ', $missing).'. Használd a list-attachments eszközt a létező csatolmányokhoz.';
        }

        // A file belonging to another project must not be sent from this mailbox.
        $foreign = $related->filter(
            fn (Attachment $attachment): bool => $attachment->project_id !== null && $attachment->project_id !== $mailbox->project_id,
        );

        if ($foreign->isNotEmpty()) {
            return 'A(z) '.$foreign->pluck('id')->join(', ')." csatolmány másik projekthez tartozik, nem küldhető a(z) „{$mailbox->name}” postafiókból.";
        }

        $ids = $related->pluck('id')->all();

        if ($documentPaths === []) {
            return array_values(array_unique($ids));
        }

        if ($mailbox->project_id === null) {
            return 'Ehhez a postafiókhoz nincs projekt rendelve, ezért dokumentumot nem csatolhatsz.';
        }

        $docs = $documents->byProjectPaths($mailbox->project_id, $documentPaths);

        if (count($docs) !== count($documentPaths)) {
            $missing = array_diff($documentPaths, $docs->pluck('path')->all());

            return 'Nincs ilyen útvonalú dokumentum a postafiók projektjében: '.implode(', ', $missing).'. Használd a search-documents eszközt a létező dokumentumokhoz.';
        }

        // Each requested document becomes an attachment so it rides the normal
        // send path and survives on a draft awaiting approval.
        foreach ($docs as $document) {
            /** @var Document $document */
            $ids[] = $attachmentService->storeFromDocument($document)->id;
        }

        return array_values(array_unique($ids));
    }
}
