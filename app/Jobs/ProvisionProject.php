<?php

namespace App\Jobs;

use App\Enums\ProjectProvisionStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Project;
use App\Repositories\Contracts\AgentRepository;
use App\Repositories\Contracts\ProjectRepository;
use App\Services\ProjectDatabaseProvisioner;
use App\Services\ProjectLegacyNoteWriter;
use App\Services\ProjectRunEnvironmentProvisioner;
use App\Services\ProjectService;
use App\Services\ProjectStackWriter;
use App\Services\Sandbox\ProjectSandbox;
use App\Services\TaskService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProvisionProject implements ShouldQueue
{
    use Queueable;

    /**
     * Cloning a large repository can take a while; give the job room beyond the
     * git clone timeout itself.
     */
    public int $timeout = 1200;

    public int $tries = 1;

    public function __construct(public Project $project) {}

    /**
     * Create the project directory on disk: `git clone` when the project was
     * created from a git link, otherwise an empty `mkdir`.
     */
    public function handle(ProjectService $projects, ProjectDatabaseProvisioner $databases): void
    {
        $repository = app(ProjectRepository::class);

        $this->project->forceFill([
            'provision_status' => ProjectProvisionStatus::Provisioning,
            'provision_error' => null,
        ]);
        $repository->save($this->project);

        if ($this->project->legacy_git_url) {
            // Modernization project: empty root + legacy source cloned into the
            // read-only `legacy/` folder (and gitignored there).
            $projects->provisionLegacy($this->project);
        } elseif ($this->project->git_url) {
            $projects->cloneRepository($this->project->git_url, $this->project->path);
        } else {
            $projects->createDirectory($this->project->path);
        }

        // Give the project its own isolated database + user so its tooling and
        // agents never reach the control plane's `laravel` database. A database
        // hiccup must not fail the whole provisioning — the directory is ready
        // and the database can be backfilled with `projects:provision-databases`.
        try {
            $databases->provision($this->project);
        } catch (Throwable $exception) {
            report($exception);
        }

        // Now the directory exists, write the project's assigned stack into its
        // CLAUDE.md so the developing agents follow it.
        app(ProjectStackWriter::class)->write($this->project);

        // For a modernization project, also record the read-only `legacy/` rule
        // in CLAUDE.md so every agent run knows not to edit (or 1:1-port) it.
        if ($this->project->legacy_git_url) {
            app(ProjectLegacyNoteWriter::class)->write($this->project);
        }

        // Make the generated project runnable with Docker: allocate its host
        // port, write the run convention, and open the DevOps task that builds
        // the run environment. Scoped to generated projects (modernize/new) — a
        // plain `git` clone is left as it came. A failure must not fail
        // provisioning; it can be backfilled with `projects:provision-run`.
        if (! $this->project->git_url) {
            try {
                app(ProjectRunEnvironmentProvisioner::class)->provision($this->project);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        // With the sandbox on, generate the project's container (compose +
        // seeded login) now, so it is ready to start. A failure must not fail
        // provisioning — it can be backfilled with `projects:provision-sandboxes`.
        if (config('developer-tool.sandbox.enabled')) {
            try {
                app(ProjectSandbox::class)->provision($this->project);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $this->project->forceFill([
            'provision_status' => ProjectProvisionStatus::Ready,
            'provision_error' => null,
        ]);
        $repository->save($this->project);

        // For a modernization project, kick off the pipeline: a task for the
        // legacy-analyst to document the cloned `legacy/` source. The project is
        // already Ready above, so a task-creation hiccup can never undo a good
        // provisioning — it is reported and swallowed.
        if ($this->project->legacy_git_url) {
            try {
                $this->createLegacyAnalysisTask();
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Create the "document the legacy system" task on the freshly provisioned
     * modernization project, assigned to the legacy-analyst agent. {@see
     * TaskService::create()} applies the global auto_start_tasks default, so the
     * run auto-starts when that is on. If the legacy-analyst agent is not synced
     * into the DB yet, the task is still created (agentless) and simply waits —
     * an agentless task is skipped by the queue, never erroring.
     */
    private function createLegacyAnalysisTask(): void
    {
        $agent = app(AgentRepository::class)->resolveByIdentifier('legacy-analyst');

        app(TaskService::class)->create($this->project, [
            'agent_id' => $agent?->id,
            'title' => 'Legacy rendszer dokumentálása',
            'type' => TaskType::Documentation->value,
            'status' => TaskStatus::Todo->value,
            'priority' => TaskPriority::High->value,
            'description' => <<<'TXT'
                Ez egy modernizációs projekt. A régi rendszer forrása a `legacy/` mappában van (csak olvasható referencia).

                Feladat: a `legacy/` kódból írj **funkcionális követelmény-dokumentációt** a `docs/legacy/` mappába — mit csinál a rendszer (funkciók, felhasználói folyamatok, útvonalak/endpointok, adatmodell, üzleti szabályok, integrációk, ütemezett jobok), NEM a régi kód szerkezetét. A titkokat (pl. `.env`, kulcsok) redaktáld. A `legacy/`-t ne szerkeszd.

                A dokumentáció a későbbi, nulláról újraírás alapja a projekt cél-stackjében. Amikor kész, futtasd a `sync-documents` eszközt, majd add át a feladatot a project-manager-nek.
                TXT,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->project->forceFill([
            'provision_status' => ProjectProvisionStatus::Failed,
            'provision_error' => $exception?->getMessage() ?? 'A projekt létrehozása váratlanul meghiúsult.',
        ]);
        app(ProjectRepository::class)->save($this->project);
    }
}
