<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A task could not be set to "done" because it was not handed off to a
 * different approver agent. Finishing a task must pass it to someone else for
 * review (not the agent who did the work), which is what keeps the serial
 * processor from re-running an agent's own task in a loop. The message is a
 * ready-to-show Hungarian explanation.
 */
class TaskHandoffException extends RuntimeException
{
    public static function approverRequired(): self
    {
        return new self('A „kész” (done) státuszhoz adj meg egy másik, jóváhagyó agentet az „agent” mezőben — nem lehet önmaga.');
    }
}
