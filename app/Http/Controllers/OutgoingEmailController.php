<?php

namespace App\Http\Controllers;

use App\Enums\OutgoingEmailStatus;
use App\Http\Requests\StoreOutgoingEmailRequest;
use App\Models\Mailbox;
use App\Models\OutgoingEmail;
use App\Repositories\Contracts\OutgoingEmailRepository;
use App\Services\AttachmentService;
use App\Services\MailboxService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Composing new mail from a mailbox, and approval of the replies the mailbox's
 * agent wrote: send a draft (or retry a failed send), or discard it.
 */
class OutgoingEmailController extends Controller
{
    public function __construct(private OutgoingEmailRepository $outgoingEmails) {}

    /**
     * The compose screen: a blank message sent from this mailbox.
     */
    public function create(Mailbox $mailbox): Response
    {
        return Inertia::render('Mailboxes/Compose', [
            'mailbox' => $mailbox->only(['id', 'name', 'email', 'from_name']),
        ]);
    }

    /**
     * Send a new message from the mailbox, with any uploaded files attached. A
     * message written here goes out right away (a human approved it by sending it).
     */
    public function store(
        StoreOutgoingEmailRequest $request,
        Mailbox $mailbox,
        MailboxService $mailboxes,
        AttachmentService $attachments,
    ): RedirectResponse {
        $attachmentIds = [];

        foreach ($request->file('attachments', []) as $file) {
            $attachmentIds[] = $attachments
                ->storeUploadedFile($mailbox->project, $file, 'upload', $request->user())
                ->id;
        }

        $outgoing = $mailboxes->compose(
            $mailbox,
            $request->recipients(),
            $request->validated('subject'),
            $request->validated('body'),
            $attachmentIds,
            autoSend: true,
        );

        if ($outgoing->status === OutgoingEmailStatus::Sent) {
            $this->toast('A levél elküldve.');
        } else {
            $this->toast("A küldés nem sikerült: {$outgoing->error}", 'error');
        }

        // A composed message lands on the outgoing list where it now appears.
        return redirect()->route('mailboxes.outgoing', $mailbox);
    }

    /**
     * Send the draft reply through the mailbox's SMTP account.
     */
    public function send(Mailbox $mailbox, OutgoingEmail $outgoingEmail, MailboxService $mailboxes): RedirectResponse
    {
        try {
            $mailboxes->sendOutgoing($outgoingEmail);

            if ($outgoingEmail->status === OutgoingEmailStatus::Sent) {
                $this->toast('A válasz elküldve.');
            } else {
                $this->toast("A küldés nem sikerült: {$outgoingEmail->error}", 'error');
            }
        } catch (RuntimeException $exception) {
            $this->toast($exception->getMessage(), 'error');
        }

        // Stay on the page the reply was sent from (mailbox list or address conversation).
        return back();
    }

    /**
     * Discard a reply that has not been sent; a sent one stays as a record.
     */
    public function destroy(Mailbox $mailbox, OutgoingEmail $outgoingEmail): RedirectResponse
    {
        if (! $outgoingEmail->status->isSendable()) {
            $this->toast('Elküldött válasz nem törölhető.', 'error');

            return back();
        }

        $this->outgoingEmails->delete($outgoingEmail);

        $this->toast('Válasz elvetve.');

        return back();
    }
}
