<?php

namespace App\Jobs;

use App\Enums\ProjectContainerStatus;
use App\Models\Project;
use App\Services\Sandbox\ProjectSandbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Start a project's sandbox sidecar from the queue worker — the only process
 * with the docker socket. The sidecar is provisioned first if missing, then the
 * project's real container state is recorded. Runs here, not in the web tier,
 * which has no docker access (plan.md II./7.1, II./12).
 */
class StartProjectSandbox implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public Project $project) {}

    public function handle(ProjectSandbox $sandbox): void
    {
        $result = $sandbox->up($this->project);

        if ($result->failed()) {
            $this->markError();

            return;
        }

        $sandbox->syncStatus($this->project);
    }

    public function failed(?Throwable $exception): void
    {
        $this->markError();
    }

    private function markError(): void
    {
        $this->project->forceFill([
            'container_status' => ProjectContainerStatus::Error,
            'container_status_checked_at' => now(),
        ])->save();
    }
}
