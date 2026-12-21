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
 * Stop a project's application from the queue worker (queued, like
 * {@see StartProjectApp}). Invokes the project's own `run.sh down`, then records
 * the real run state.
 */
class StopProjectApp implements ShouldQueue
{
    use Queueable;

    public int $timeout = 240;

    public int $tries = 1;

    public function __construct(public Project $project) {}

    public function handle(ProjectAppRunner $runner, CaddySiteWriter $caddy): void
    {
        try {
            if (! $runner->isRunnable($this->project)) {
                $this->project->forceFill([
                    'app_run_status' => ProjectAppRunStatus::Stopped,
                    'app_run_status_checked_at' => now(),
                ])->save();

                return;
            }

            $result = $runner->down($this->project);

            if ($result->failed()) {
                $this->markError();

                return;
            }

            $runner->syncStatus($this->project);
        } finally {
            // Drop the project's public subdomain once it's no longer running
            // (no-op unless the public-proxy is configured).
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
