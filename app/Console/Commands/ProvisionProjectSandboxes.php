<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Sandbox\ProjectSandbox;
use Illuminate\Console\Command;
use Throwable;

/**
 * Generate the sandbox compose file for existing projects that predate the
 * feature, the way `projects:provision-databases` backfills the per-project
 * databases (plan.md II./15 step 5). Idempotent: an already provisioned project
 * just gets its compose rewritten cheaply. The login is the shared claude-config
 * volume, mounted live — nothing per-project to seed.
 */
class ProvisionProjectSandboxes extends Command
{
    protected $signature = 'projects:provision-sandboxes {--project= : Csak ezt a projektet (név)}';

    protected $description = 'Legenerálja a meglévő projektek sandbox-ját (compose + bejelentkezés).';

    public function handle(ProjectSandbox $sandbox): int
    {
        if (! config('developer-tool.sandbox.enabled')) {
            $this->warn('A projekt-sandbox nincs bekapcsolva (DEVELOPER_TOOL_SANDBOX_ENABLED).');

            return self::SUCCESS;
        }

        $query = Project::query();

        if ($name = $this->option('project')) {
            $query->where('name', $name);
        }

        $provisioned = 0;

        foreach ($query->get() as $project) {
            try {
                $sandbox->provision($project);
                $provisioned++;
                $this->line("  {$project->name}: kész");
            } catch (Throwable $exception) {
                $this->error("  {$project->name}: {$exception->getMessage()}");
            }
        }

        $this->info("Kész — {$provisioned} projekt sandbox-a legenerálva.");

        return self::SUCCESS;
    }
}
