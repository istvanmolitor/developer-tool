<?php

namespace App\Enums;

use App\Services\Sandbox\ProjectSandbox;

/**
 * The real running state of a project's sandbox sidecar container, as last
 * checked against the docker daemon (see {@see ProjectSandbox}).
 * Stored on the project so the chat/run path can decide whether a run may start
 * without hitting the daemon on every call.
 */
enum ProjectContainerStatus: string
{
    /** No container running (never started, stopped, or removed). */
    case Stopped = 'stopped';

    /** A start was issued; the container is coming up. */
    case Starting = 'starting';

    /** The container is up and can serve `claude -p` runs. */
    case Running = 'running';

    /** A stop was issued; the container is going down. */
    case Stopping = 'stopping';

    /** The last start/stop or status check failed; see the logs. */
    case Error = 'error';

    public function isRunning(): bool
    {
        return $this === self::Running;
    }

    public function isTransitioning(): bool
    {
        return in_array($this, [self::Starting, self::Stopping], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Stopped => 'Leállítva',
            self::Starting => 'Indul',
            self::Running => 'Fut',
            self::Stopping => 'Leáll',
            self::Error => 'Hiba',
        };
    }
}
