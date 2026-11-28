<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\IncomingEmail;
use App\Models\Mailbox;
use App\Services\MailboxService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncomingEmailController extends Controller
{
    /**
     * Have the mailbox's agent read the message: it receives the message as a prompt on the mailbox's project.
     */
    public function read(Request $request, Mailbox $mailbox, IncomingEmail $incomingEmail, MailboxService $mailboxes): RedirectResponse
    {
        try {
            $mailboxes->sendToAgent($incomingEmail, $request->user());

            $this->toast('Az agent megkapta a levelet.');
        } catch (RuntimeException $exception) {
            $this->toast($exception->getMessage(), 'error');
        }

        // Stay on the list the action was started from, with its filters and page.
        return back();
    }

    /**
     * Delete a message: it goes from the IMAP server and from the downloaded copy
     * alike. When the server copy cannot be removed, nothing is deleted here either.
     */
    public function destroy(Mailbox $mailbox, IncomingEmail $incomingEmail, MailboxService $mailboxes): RedirectResponse
    {
        try {
            $mailboxes->deleteIncoming($incomingEmail);

            $this->toast('Levél törölve a postafiókból és a szerverről is.');
        } catch (RuntimeException $exception) {
            report($exception);
            $this->toast($exception->getMessage(), 'error');
        }

        return back();
    }

    /**
     * Download an attachment of a message. It is always sent as a download, never rendered
     * inline, so a sender-supplied HTML or SVG file cannot run in the app's origin.
     */
    public function downloadAttachment(Mailbox $mailbox, IncomingEmail $incomingEmail, Attachment $attachment): StreamedResponse
    {
        // The attachment must belong to this message.
        abort_unless($incomingEmail->attachments()->whereKey($attachment->getKey())->exists(), 404);

        return $attachment->toDownloadResponse();
    }
}
