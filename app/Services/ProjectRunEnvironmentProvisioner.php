<?php

namespace App\Services;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Project;
use App\Repositories\Contracts\AgentRepository;

/**
 * The PLATFORM half of "every generated project is runnable with Docker":
 * allocate the project's host port, write the run CONVENTION into its CLAUDE.md,
 * and open a DevOps task to build the actual run environment (Dockerfile/compose
 * /run.sh) for the project's real stack. The AGENT half — authoring those files
 * — is left to the DevOps agent that task is assigned to.
 *
 * Idempotent: the port is allocated once and kept, the convention block is
 * rewritten in place, and the DevOps task is created only if one is not already
 * open for the project. Safe to call on every (re)provision and from the
 * `projects:provision-run` backfill.
 */
class ProjectRunEnvironmentProvisioner
{
    /**
     * The title of the auto-created DevOps task, also used as the idempotency
     * marker so re-provisioning never opens a second one.
     */
    public const TASK_TITLE = 'Docker futtatókörnyezet elkészítése';

    public function __construct(
        private ProjectAppPortAllocator $ports,
        private ProjectRunConventionWriter $convention,
        private AgentRepository $agents,
    ) {}

    /**
     * Prepare the project's run environment: allocate its port, write the run
     * convention, and ensure the DevOps task exists. No-op when the feature is
     * off or the project directory is not on disk yet.
     */
    public function provision(Project $project): void
    {
        if (! config('developer-tool.run.enabled')) {
            return;
        }

        if (! is_dir($project->path)) {
            return;
        }

        $this->ports->allocate($project);
        $this->writeEnvPort($project);
        $this->convention->write($project);
        $this->ensureTask($project);
    }

    /**
     * Patch the project's `.env` so `APP_PORT` matches the allocated port — the
     * value the run convention pins — so a developer running `./run.sh` from the
     * host (where the platform does not inject it) still publishes on the right
     * port. Existing key is replaced in place; the file is left otherwise
     * untouched. Skipped when there is no `.env` yet (a brand-new project gets it
     * once its stack scaffolds one; the convention block still carries the value).
     */
    private function writeEnvPort(Project $project): void
    {
        $path = rtrim($project->path, '/').'/.env';

        if (! is_file($path) || $project->app_port === null) {
            return;
        }

        $contents = (string) file_get_contents($path);
        $line = 'APP_PORT='.$project->app_port;
        $pattern = '/^APP_PORT=.*$/m';

        $contents = preg_match($pattern, $contents) === 1
            ? (string) preg_replace($pattern, $line, $contents)
            : rtrim($contents, "\n")."\n".$line."\n";

        file_put_contents($path, ltrim($contents, "\n"));
    }

    /**
     * Open the "build a Docker run environment" task for the DevOps agent, unless
     * one already exists for the project. {@see TaskService::create()} applies the
     * global auto_start_tasks default, so the run auto-starts when that is on; if
     * the devops agent is not synced into the DB yet, the task is still created
     * (agentless) and simply waits.
     *
     * {@see TaskService} is resolved lazily (not constructor-injected) to avoid a
     * container cycle: TaskService pulls in the task queue processor, which is
     * heavier than this writer needs for the port/convention path.
     */
    private function ensureTask(Project $project): void
    {
        if ($project->tasks()->where('title', self::TASK_TITLE)->exists()) {
            return;
        }

        $agent = $this->agents->resolveByIdentifier((string) config('developer-tool.run.agent', 'devops'));

        $port = $project->app_port;
        $script = (string) config('developer-tool.run.script', 'run.sh');

        app(TaskService::class)->create($project, [
            'agent_id' => $agent?->id,
            'title' => self::TASK_TITLE,
            'type' => TaskType::Other->value,
            'status' => TaskStatus::Todo->value,
            'priority' => TaskPriority::Medium->value,
            'description' => <<<TXT
                Készíts **Docker-alapú futtatókörnyezetet** ehhez a projekthez a projekt valódi stackjéhez igazítva,
                hogy egyetlen paranccsal elindítható legyen. A pontos keretet a projekt `CLAUDE.md`-jének
                „Futtatás — Docker (kötelező)" szakasza írja le — tartsd be.

                Elvárt eredmény:
                - A projekt gyökerében egy futtatható `./{$script}`, amely támogatja: `up`, `down`, `status`
                  (argumentum nélkül: `up` + logkövetés).
                - Az app a `APP_PORT` host-porton (a projekt kiosztott portja: **{$port}**) legyen elérhető:
                  `http://localhost:{$port}`.
                - A szükséges `Dockerfile`/`compose` a stackhez illesztve; a bind-mount forrása `\${DT_PROJECT_PATH:-.}`.
                - Csak Dockerre támaszkodj (ne feltételezz host-oldali telepítést a futtatáshoz).

                Adatbázis: a `.env` már tartalmazza a projekt saját `proj_*` DB-jének adatait. Használhatod a megosztott
                MySQL-t (csatlakozz a külső hálózatra, hogy a `mysql` hostnév feloldódjon), vagy indíthatsz saját
                DB-konténert — de a `.env` `DB_HOST`/`DB_DATABASE` értékeit ne írd át.

                Amikor kész, ellenőrizd, hogy `./{$script} up` elindítja és az app elérhető a megadott porton, majd add
                át a feladatot a project-manager-nek.
                TXT,
        ]);
    }
}
