<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Services\DocumentService;
use App\Services\ProjectService;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    /**
     * Seed the projects and their documents.
     *
     * Every directory under the configured projects directory is imported as a
     * project, and each project's `docs` folder is loaded into the documents
     * table, so a fresh migration reflects what is already on disk.
     */
    public function run(ProjectService $projects, DocumentService $document): void
    {
        // Ensure the permanent system project exists (row + directory) before the
        // disk import, so it is registered by name and the import skips its folder.
        $system = $projects->systemProject();
        $this->command?->info("Rendszerprojekt kész: {$system->name}");

        // Register any project directory on disk that is not yet a project.
        $imported = $projects->importFromDisk();

        foreach ($imported as $name) {
            $this->command?->info("Projekt importálva: {$name}");
        }

        // Load each project's document folder into the database.
        Project::query()->each(function (Project $project) use ($document): void {
            $document->syncProject($project);
        });
    }
}
