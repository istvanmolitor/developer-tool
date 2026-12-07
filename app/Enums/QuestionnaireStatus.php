<?php

namespace App\Enums;

enum QuestionnaireStatus: string
{
    /** Being built by the agent — not sent to the recipient yet. */
    case Draft = 'draft';

    /** Emailed to the recipient; waiting to be filled in. */
    case Sent = 'sent';

    /** The recipient submitted their answers; waiting for internal approval. */
    case Answered = 'answered';

    /** An internal user approved the answers; the sending agent has been notified. */
    case Approved = 'approved';

    /**
     * Whether the recipient may still open and edit the answer form: while it is
     * out for filling (sent) or has answers that are not yet approved (answered).
     */
    public function isEditableByRecipient(): bool
    {
        return in_array($this, [self::Sent, self::Answered], true);
    }

    /**
     * Whether an internal user may approve the questionnaire now — only once the
     * recipient has submitted their answers.
     */
    public function isApprovable(): bool
    {
        return $this === self::Answered;
    }

    /**
     * Whether the questionnaire has been sent out (so it can no longer be edited
     * as a draft by the agent).
     */
    public function isSent(): bool
    {
        return $this !== self::Draft;
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Piszkozat',
            self::Sent => 'Kiküldve',
            self::Answered => 'Kitöltve',
            self::Approved => 'Jóváhagyva',
        };
    }
}
