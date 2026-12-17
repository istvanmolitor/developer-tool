<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\ProjectRunEnvironmentProvisioner;
use Illuminate\Console\Command;
use Throwable;

/**
 * Backfill the Docker run environment for existing projects: allocate each one's
 * host port, (re)write its run convention, and open the DevOps task that builds
 * the run environment. Idempotent — like {@see ProvisionProjectDatabases}, this
 * can be run any time to bring older projects up to the current convention.
 */
class ProvisionProjectRun extends Command
{
    protected $signature = 'projects:provision-run {--project= : Csak ezt a projektet (név)}';

    protected $description = 'Minden projektnek kioszt egy app-portot, beírja a Docker futtatási konvenciót, és felveszi a DevOps feladatot a futtatókörnyezet elkészítésére.';

    public function handle(ProjectRunEnvironmentProvisioner $provisioner): int
    {
        if (! config('developer-tool.run.enabled')) {
            $this->warn('A futtatókörnyezet-funkció ki van kapcsolva (developer-tool.run.enabled).');

            return self::SUCCESS;
        }

        $query = Project::query();

        if ($name = $this->option('project')) {
            $query->where('name', $name);
        }

        $projects = $query->get();

        if ($projects->isEmpty()) {
            $this->warn('Nincs feldolgozandó projekt.');

            return self::SUCCESS;
        }

        foreach ($projects as $project) {
            if (! is_dir($project->path)) {
                $this->warn("• {$project->name}: a mappa nem létezik, kihagyva ({$project->path}).");

                continue;
            }

            try {
                $provisioner->provision($project);
                $this->info("✓ {$project->name} → app-port: {$project->refresh()->app_port}");
            } catch (Throwable $e) {
                $this->error("✗ {$project->name}: ".$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
