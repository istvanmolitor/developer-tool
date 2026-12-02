<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A task link could not be created because it broke a rule (self-link,
 * cross-project, duplicate, or a dependency cycle). The message is a
 * ready-to-show Hungarian explanation.
 */
class TaskLinkException extends RuntimeException
{
    public static function selfLink(): self
    {
        return new self('Egy feladat nem kapcsolható önmagához.');
    }

    public static function crossProject(): self
    {
        return new self('Csak ugyanazon projekt feladatai kapcsolhatók össze.');
    }

    public static function duplicate(): self
    {
        return new self('Ez a kapcsolat már létezik a két feladat között.');
    }

    public static function cycle(): self
    {
        return new self('Ez a kapcsolat körkörös függőséget hozna létre, ezért nem jöhet létre.');
    }
}
