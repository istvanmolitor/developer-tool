<?php

namespace App\Jobs;

use App\Enums\ProjectAppRunStatus;
use App\Models\Project;
use App\Services\CaddySiteWriter;
use App\Services\ProjectAppRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Start a project's application from the queue worker — the only process with
 * the docker socket. Invokes the project's own `run.sh up`, then records the
 * real run state. The web tier dispatches this; it has no docker access.
 */
class StartProjectApp implements ShouldQueue
{
    use Queueable;

    public int $timeout = 360;

    public int $tries = 1;

    public function __construct(public Project $project) {}

    public function handle(ProjectAppRunner $runner, CaddySiteWriter $caddy): void
    {
        try {
            if (! $runner->isRunnable($this->project)) {
                $this->markError();

                return;
            }

            $result = $runner->up($this->project);

            if ($result->failed()) {
                $this->markError();

                return;
            }

            $runner->syncStatus($this->project);
        } finally {
            // Publish/refresh the project's public subdomain once its run state is
            // settled (no-op unless the public-proxy is configured).
            $caddy->sync();
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->markError();
    }

    private function markError(): void
    {
        $this->project->forceFill([
            'app_run_status' => ProjectAppRunStatus::Error,
            'app_run_status_checked_at' => now(),
        ])->save();
    }
}
