<?php

namespace App\Jobs;

use App\Enums\ProjectContainerStatus;
use App\Models\Project;
use App\Services\Sandbox\ProjectSandbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Stop a project's sandbox sidecar from the queue worker (the only process with
 * the docker socket). The container is stopped, not removed, so a restart is
 * quick; the project's real state is then recorded (plan.md II./7.1).
 */
class StopProjectSandbox implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public int $tries = 1;

    public function __construct(public Project $project) {}

    public function handle(ProjectSandbox $sandbox): void
    {
        $result = $sandbox->stop($this->project);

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
