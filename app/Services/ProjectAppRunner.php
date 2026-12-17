<?php

namespace App\Services;

use App\Enums\ProjectAppRunStatus;
use App\Jobs\StartProjectApp;
use App\Jobs\StopProjectApp;
use App\Models\Project;
use App\Services\Sandbox\ProjectSandbox;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;

/**
 * Drives a project's APPLICATION run script (`run.sh up/down/status`) on behalf
 * of the UI. The script and its Docker files are authored by the DevOps agent
 * for the project's real stack; this service only invokes the agreed entrypoint
 * and reconciles the project's run state.
 *
 * Everything here runs from the queue worker — the only process with the docker
 * socket (like {@see ProjectSandbox}). The web tier never
 * calls it directly; it dispatches {@see StartProjectApp} /
 * {@see StopProjectApp}.
 *
 * The script is run in the project directory as the queue worker SEES it
 * (container path), but the compose inside it bind-mounts using the HOST path —
 * so the worker passes that host path as DT_PROJECT_PATH (and APP_PORT), exactly
 * the two variables the run convention pins. A human running ./run.sh from the
 * host gets neither and falls back to `.` / the .env's APP_PORT, which already
 * resolve correctly there.
 */
class ProjectAppRunner
{
    /**
     * Whether the DevOps agent has produced the run script yet. Until then there
     * is nothing for the platform to start.
     */
    public function isRunnable(Project $project): bool
    {
        return is_file($this->scriptPath($project));
    }

    /**
     * Start the project's app (detached). A project without a run script yet
     * returns a failed result the caller turns into an Error state.
     */
    public function up(Project $project): ProcessResult
    {
        return $this->run($project, 'up', 300);
    }

    /**
     * Stop the project's app.
     */
    public function down(Project $project): ProcessResult
    {
        return $this->run($project, 'down', 180);
    }

    /**
     * The real run state, asked of the project's own `run.sh status`. A missing
     * script or a failed/ambiguous query is reported, never guessed.
     */
    public function status(Project $project): ProjectAppRunStatus
    {
        if (! $this->isRunnable($project)) {
            return ProjectAppRunStatus::Stopped;
        }

        $result = $this->run($project, 'status', 30);

        if ($result->failed()) {
            return ProjectAppRunStatus::Stopped;
        }

        return str_contains($result->output(), 'running')
            ? ProjectAppRunStatus::Running
            : ProjectAppRunStatus::Stopped;
    }

    /**
     * Ask for the real state and persist it on the project.
     */
    public function syncStatus(Project $project): ProjectAppRunStatus
    {
        $status = $this->status($project);

        $project->forceFill([
            'app_run_status' => $status,
            'app_run_status_checked_at' => now(),
        ])->save();

        return $status;
    }

    /**
     * Invoke `bash run.sh <command>` in the project directory with the convention
     * env (DT_PROJECT_PATH, APP_PORT) plus the docker CLI config the sail-uid
     * worker needs for `docker compose` plugin discovery.
     */
    private function run(Project $project, string $command, int $timeout): ProcessResult
    {
        $script = (string) config('developer-tool.run.script', 'run.sh');

        return Process::path($project->path)
            ->timeout($timeout)
            ->env($this->env($project))
            ->run(['bash', $script, $command]);
    }

    private function scriptPath(Project $project): string
    {
        return rtrim($project->path, '/').'/'.(string) config('developer-tool.run.script', 'run.sh');
    }

    /**
     * The project directory as the HOST daemon resolves it (container
     * `projects_path` prefix swapped for the host `projects_host_path`), so the
     * compose bind-mounts inside run.sh point at a path the daemon can see.
     * Mirrors {@see ProjectSandbox::projectHostPath()}.
     */
    private function projectHostPath(Project $project): string
    {
        $containerRoot = rtrim((string) config('developer-tool.projects_path'), '/');
        $hostRoot = rtrim((string) (config('developer-tool.projects_host_path') ?: config('developer-tool.projects_path')), '/');

        if (str_starts_with($project->path, $containerRoot)) {
            return $hostRoot.substr($project->path, strlen($containerRoot));
        }

        return $project->path;
    }

    /**
     * Environment for the run script: the convention's DT_PROJECT_PATH + APP_PORT,
     * plus DOCKER_CONFIG so the sail-uid queue worker (which inherits HOME=/root)
     * can run `docker compose` — see {@see ProjectSandbox}
     * for why that matters.
     *
     * @return array<string, string>
     */
    private function env(Project $project): array
    {
        $env = [
            'DT_PROJECT_PATH' => $this->projectHostPath($project),
        ];

        if ($project->app_port !== null) {
            $env['APP_PORT'] = (string) $project->app_port;
        }

        $home = (string) config('developer-tool.claude.home');

        if ($home !== '') {
            $env['DOCKER_CONFIG'] = rtrim($home, '/').'/.docker';
        }

        return $env;
    }
}
