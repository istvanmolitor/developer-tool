<?php

namespace App\Enums;

enum PromptRunStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Failed], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Várakozik',
            self::Running => 'Fut',
            self::Completed => 'Kész',
            self::Failed => 'Hibás',
        };
    }
}
