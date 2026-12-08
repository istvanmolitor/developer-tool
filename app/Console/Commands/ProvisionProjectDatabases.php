<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\ProjectDatabaseProvisioner;
use Illuminate\Console\Command;
use Throwable;

class ProvisionProjectDatabases extends Command
{
    protected $signature = 'projects:provision-databases {--project= : Csak ezt a projektet (név)}';

    protected $description = 'Minden (nem rendszer) projektnek létrehozza a saját, elkülönített adatbázisát és felhasználóját, és beírja a .env-be.';

    public function handle(ProjectDatabaseProvisioner $databases): int
    {
        $query = Project::query()->where('is_system', false);

        if ($name = $this->option('project')) {
            $query->where('name', $name);
        }

        $projects = $query->get();

        if ($projects->isEmpty()) {
            $this->warn('Nincs feldolgozandó projekt.');

            return self::SUCCESS;
        }

        foreach ($projects as $project) {
            try {
                $credentials = $databases->provision($project);
                $this->info("✓ {$project->name} → adatbázis: {$credentials['database']}, user: {$credentials['username']}");
            } catch (Throwable $e) {
                $this->error("✗ {$project->name}: ".$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
