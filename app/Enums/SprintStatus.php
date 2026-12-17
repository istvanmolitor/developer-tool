<?php

namespace App\Enums;

enum SprintStatus: string
{
    /** Being planned — not started yet. */
    case Planned = 'planned';

    /** Currently running. */
    case Active = 'active';

    /** Finished. */
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Tervezett',
            self::Active => 'Aktív',
            self::Completed => 'Lezárt',
        };
    }
}
