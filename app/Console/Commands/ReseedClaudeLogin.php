<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Sandbox\ProjectSandbox;
use Illuminate\Console\Command;
use Throwable;

/**
 * Re-seed every project's sandbox login from the current shared control-plane
 * login. Run by hand after re-logging into the shared account: each project
 * keeps its OWN copy of the credentials, so a fresh shared login does not reach
 * them until it is copied over again (plan.md II./14 step 4).
 */
class ReseedClaudeLogin extends Command
{
    protected $signature = 'projects:reseed-claude-login {--project= : Csak ezt a projektet (név)}';

    protected $description = 'Felülírja a projektek sandbox-bejelentkezését a jelenlegi közös claude loginnal.';

    public function handle(ProjectSandbox $sandbox): int
    {
        $query = Project::query();

        if ($name = $this->option('project')) {
            $query->where('name', $name);
        }

        $reseeded = 0;

        foreach ($query->get() as $project) {
            if (! $sandbox->isProvisioned($project)) {
                continue;
            }

            try {
                $sandbox->reseedClaudeLogin($project);
                $reseeded++;
                $this->line("  {$project->name}: újraseedelve");
            } catch (Throwable $exception) {
                $this->error("  {$project->name}: {$exception->getMessage()}");
            }
        }

        $this->info("Kész — {$reseeded} projekt bejelentkezése frissítve.");

        return self::SUCCESS;
    }
}
