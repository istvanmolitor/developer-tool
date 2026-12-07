<?php

namespace App\Enums;

enum QuestionType: string
{
    /** Single-line free text. */
    case Text = 'text';

    /** Multi-line free text. */
    case Textarea = 'textarea';

    /** A number. */
    case Number = 'number';

    /** Yes / no. */
    case Boolean = 'boolean';

    /** One value picked from a fixed list of options. */
    case Choice = 'choice';

    /**
     * Whether this type carries its own list of options (stored in the question's
     * `options` column).
     */
    public function hasOptions(): bool
    {
        return $this === self::Choice;
    }

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Szöveg',
            self::Textarea => 'Hosszú szöveg',
            self::Number => 'Szám',
            self::Boolean => 'Igen / nem',
            self::Choice => 'Választás',
        };
    }
}
