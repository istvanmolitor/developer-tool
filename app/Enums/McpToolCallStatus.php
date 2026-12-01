<?php

namespace App\Enums;

enum McpToolCallStatus: string
{
    case Ok = 'ok';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'Sikeres',
            self::Error => 'Hibás',
        };
    }
}
