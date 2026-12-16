<?php

namespace App\Services\Sandbox;

use App\Enums\ProjectContainerStatus;
use App\Models\Project;
use App\Services\ClaudePromptRunner;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Drives a project's sandbox sidecar: the single `claude` container a project's
 * `claude -p` runs execute in, isolated from the control plane (plan.md). It
 * generates the container's compose file, starts/stops it through the host
 * docker daemon, and reports its real state.
 *
 * Everything here runs from the queue worker, the only process with the docker
 * socket and the sandbox-state mount (plan.md II./5.2, II./12). The web tier
 * never calls this directly — it dispatches jobs.
 *
 * Two views of the same directories matter (plan.md II./5.2): the queue worker
 * READS/WRITES the generated compose through its own container path
 * ({@see statePath()}), but every bind-mount SOURCE inside the generated compose
 * must be a HOST path ({@see projectHostPath()}), because the host daemon — not
 * the queue container — resolves it.
 *
 * The claude LOGIN is NOT copied per project. Every sidecar mounts the one
 * shared `claude-config` Docker volume (the same login the control plane uses)
 * at /claude-config, so all runs share a single, live, self-refreshing login.
 * A per-project copy was unsafe: claude's OAuth refresh token is single-use and
 * rotates on refresh, so the first project to run after a login would invalidate
 * the token every later-seeded project still held, leaving freshly created
 * projects logged out. One shared holder avoids that; concurrent writes are a
 * non-issue because runs are serial (one at a time).
 */
class ProjectSandbox
{
    /**
     * The per-project state directory as the QUEUE CONTAINER sees it — where the
     * PHP code reads and writes the compose file and the seeded login.
     */
    public function statePath(Project $project): string
    {
        return $this->joinSlug((string) config('developer-tool.sandbox.state_path'), $project);
    }

    /**
     * The project's own directory as the HOST daemon resolves it: the container
     * `projects_path` prefix swapped for the host `projects_host_path`. Mounted
     * into the sidecar as /workspace.
     */
    public function projectHostPath(Project $project): string
    {
        $containerRoot = rtrim((string) config('developer-tool.projects_path'), '/');
        $hostRoot = rtrim((string) (config('developer-tool.projects_host_path') ?: config('developer-tool.projects_path')), '/');

        if (str_starts_with($project->path, $containerRoot)) {
            return $hostRoot.substr($project->path, strlen($containerRoot));
        }

        return $project->path;
    }

    /**
     * Whether the sandbox has already been generated for this project.
     */
    public function isProvisioned(Project $project): bool
    {
        return is_file($this->composeFile($project));
    }

    /**
     * Generate the sandbox for a project, idempotently: create its state
     * directory and write its compose file. Safe to call again — an existing
     * compose is simply rewritten (cheap, keeps it current). The claude login is
     * not seeded here: every sidecar mounts the one shared `claude-config` volume
     * live (see the class docblock), so there is nothing per-project to copy.
     */
    public function provision(Project $project): void
    {
        $state = $this->statePath($project);

        if (! is_dir($state) && ! @mkdir($state, 0700, true) && ! is_dir($state)) {
            throw new RuntimeException("Nem sikerült létrehozni a sandbox állapot-mappát: {$state}");
        }

        file_put_contents($this->composeFile($project), $this->renderCompose($project));
    }

    /**
     * Start the project's sidecar (idempotent: provisions it first if missing).
     */
    public function up(Project $project): ProcessResult
    {
        if (! $this->isProvisioned($project)) {
            $this->provision($project);
        }

        return $this->compose($project, ['up', '-d'], 180);
    }

    /**
     * Stop the project's sidecar without removing it, so a restart is quick
     * (plan.md II./7.1). A never-provisioned project has nothing to stop.
     */
    public function stop(Project $project): ProcessResult
    {
        return $this->compose($project, ['stop'], 120);
    }

    /**
     * Stop a sidecar addressed only by the project's name — used when the
     * project row is being deleted, so there is no model to persist a status
     * onto (and nothing to resurrect). Derives the compose file and project name
     * from the slug alone; a missing compose file is a no-op success.
     */
    public function stopByName(string $name): ProcessResult
    {
        $slug = Str::slug($name);
        $root = rtrim((string) config('developer-tool.sandbox.state_path'), '/');
        $composeFile = $root.'/'.$slug.'/docker-compose.yml';

        return Process::timeout(120)->env($this->dockerEnv())->run([
            'docker', 'compose',
            '-f', $composeFile,
            '-p', 'sandbox-'.$slug,
            'stop',
        ]);
    }

    /**
     * The real running state of the sidecar, asked of the docker daemon. A
     * failed query is reported as {@see ProjectContainerStatus::Error} rather
     * than guessed.
     */
    public function status(Project $project): ProjectContainerStatus
    {
        if (! $this->isProvisioned($project)) {
            return ProjectContainerStatus::Stopped;
        }

        $result = $this->compose($project, ['ps', '--quiet', '--status', 'running'], 30);

        if ($result->failed()) {
            return ProjectContainerStatus::Error;
        }

        return trim($result->output()) === ''
            ? ProjectContainerStatus::Stopped
            : ProjectContainerStatus::Running;
    }

    /**
     * Ask the daemon for the real state and persist it on the project, so the
     * run path can read it without calling docker every time (plan.md II./7.2).
     */
    public function syncStatus(Project $project): ProjectContainerStatus
    {
        $status = $this->status($project);

        $project->forceFill([
            'container_status' => $status,
            'container_status_checked_at' => now(),
        ])->save();

        return $status;
    }

    /**
     * Run a command inside the project's sidecar, in /workspace, returning its
     * result. This is how {@see ClaudePromptRunner} runs `claude -p`
     * in the sandbox instead of in the queue container.
     *
     * @param  list<string>  $command
     */
    public function exec(Project $project, array $command, int $timeout): ProcessResult
    {
        return $this->compose($project, ['exec', '-T', '-w', '/workspace', 'claude', ...$command], $timeout);
    }

    /**
     * Run a `docker compose` subcommand for this project's sandbox. The `-f` flag
     * takes the CONTAINER-view path (the queue worker reads the file from its own
     * mount); the bind-mount sources inside that file are host paths.
     *
     * @param  list<string>  $arguments
     */
    private function compose(Project $project, array $arguments, int $timeout): ProcessResult
    {
        return Process::timeout($timeout)->env($this->dockerEnv())->run([
            'docker', 'compose',
            '-f', $this->composeFile($project),
            '-p', $this->composeProject($project),
            ...$arguments,
        ]);
    }

    /**
     * Environment for every `docker` invocation. The queue worker runs these as
     * the sail user but inherits HOME=/root (leaked from supervisor), so the
     * docker CLI tries to read /root/.docker — which sail cannot. That both prints
     * a "permission denied" config warning AND aborts CLI-plugin discovery, so
     * `docker compose` is no longer recognised and `docker compose -f …` parses as
     * bare `docker -f …` ("unknown shorthand flag: 'f'"), failing every sandbox
     * up/exec/stop. Pointing DOCKER_CONFIG at a sail-readable directory
     * (the claude home's .docker) restores plugin discovery and silences the
     * warning. Left untouched outside the container, where HOME is already correct.
     *
     * @return array<string, string>
     */
    private function dockerEnv(): array
    {
        $home = (string) config('developer-tool.claude.home');

        return $home === ''
            ? []
            : ['DOCKER_CONFIG' => rtrim($home, '/').'/.docker'];
    }

    private function composeFile(Project $project): string
    {
        return $this->statePath($project).'/docker-compose.yml';
    }

    /**
     * The docker compose project name — namespaces the sidecar's container and
     * network so projects never collide.
     */
    private function composeProject(Project $project): string
    {
        return 'sandbox-'.$this->slug($project);
    }

    /**
     * The name of the project's sandbox sidecar container (`sandbox-<slug>`) —
     * the one `claude` runs in when the sandbox is enabled. Matches the
     * generated compose's `container_name`.
     */
    public function containerName(Project $project): string
    {
        return 'sandbox-'.$this->slug($project);
    }

    private function slug(Project $project): string
    {
        return Str::slug($project->name);
    }

    private function joinSlug(string $root, Project $project): string
    {
        return rtrim($root, '/').'/'.$this->slug($project);
    }

    /**
     * The single-`claude`-service compose file (plan.md II./5.1), on its own
     * bridge network — NOT the control plane's `sail` network, so the sidecar
     * cannot reach the control plane's mysql/redis/es (plan.md I.1 decision 4).
     * The sidecar runs as the queue worker's uid so it can read and write the
     * mounted login and project files without an ownership clash.
     *
     * The login is the shared `claude-config` volume (declared external here,
     * mounted at /claude-config) — the very same volume the control plane's
     * web/queue containers use, so a re-login reaches every sandbox live and no
     * per-project credential copy can go stale (see the class docblock). Only
     * /workspace (this one project) is project-specific.
     */
    private function renderCompose(Project $project): string
    {
        $slug = $this->slug($project);
        $image = (string) config('developer-tool.sandbox.runner_image');
        $user = posix_getuid().':'.posix_getgid();
        $workspace = $this->projectHostPath($project);
        $claudeVolume = (string) config('developer-tool.claude.config_volume');

        return <<<YAML
        # Generated by developer-tool — do NOT edit or commit. See plan.md.
        services:
          claude:
            image: {$image}
            container_name: sandbox-{$slug}
            working_dir: /workspace
            user: "{$user}"
            command: ["sleep", "infinity"]
            environment:
              CLAUDE_CONFIG_DIR: /claude-config
              ENABLE_TOOL_SEARCH: "false"
            volumes:
              - "{$workspace}:/workspace"
              - "claude-config:/claude-config"
            extra_hosts:
              - "host.docker.internal:host-gateway"
            networks:
              - sandbox
            restart: unless-stopped
        networks:
          sandbox:
            name: sandbox-{$slug}
            driver: bridge
        volumes:
          claude-config:
            external: true
            name: {$claudeVolume}

        YAML;
    }
}
