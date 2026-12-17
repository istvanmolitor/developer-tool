<?php

namespace App\Enums;

use App\Services\ProjectAppRunner;

/**
 * The last-known run state of a project's *application* (the app the DevOps
 * agent made runnable via `run.sh`), as last checked against the docker daemon
 * (see {@see ProjectAppRunner}). Distinct from {@see ProjectContainerStatus},
 * which tracks the project's `claude -p` sandbox sidecar — this is the project's
 * own app that a developer (or the UI "Run" button) starts.
 */
enum ProjectAppRunStatus: string
{
    /** The app is not running (never started, stopped, or removed). */
    case Stopped = 'stopped';

    /** A start was issued; the app is coming up. */
    case Starting = 'starting';

    /** The app is up and reachable on its published port. */
    case Running = 'running';

    /** A stop was issued; the app is going down. */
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
