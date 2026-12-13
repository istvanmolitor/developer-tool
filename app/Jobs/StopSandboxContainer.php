<?php

namespace App\Jobs;

use App\Services\Sandbox\ProjectSandbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Stop a project's sandbox sidecar addressed only by name, used when the project
 * is being deleted. It carries a plain string, not a model, so it survives the
 * row's deletion and never writes a status back (which would resurrect the
 * deleted project). The compose file is left on disk (plan.md II./7.4).
 */
class StopSandboxContainer implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public int $tries = 1;

    public function __construct(public string $projectName) {}

    public function handle(ProjectSandbox $sandbox): void
    {
        $sandbox->stopByName($this->projectName);
    }
}
