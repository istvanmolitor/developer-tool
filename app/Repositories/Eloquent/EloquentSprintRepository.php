<?php

namespace App\Repositories\Eloquent;

use App\Models\Project;
use App\Models\Sprint;
use App\Repositories\Contracts\SprintRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends EloquentRepository<Sprint>
 */
class EloquentSprintRepository extends EloquentRepository implements SprintRepository
{
    protected function model(): string
    {
        return Sprint::class;
    }

    public function forProject(Project $project): Collection
    {
        return $this->newQuery()
            ->where('project_id', $project->id)
            ->latest('id')
            ->get();
    }

    public function forProjectWithTaskCounts(Project $project): Collection
    {
        return $this->newQuery()
            ->where('project_id', $project->id)
            ->withCount('tasks')
            ->latest('id')
            ->get();
    }
}
