<?php

namespace App\Repositories\Eloquent;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\Task;
use App\Repositories\Contracts\SprintRepository;
use Illuminate\Database\Eloquent\Builder;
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

    public function candidateTasks(Sprint $sprint): Collection
    {
        return Task::query()
            ->where('project_id', $sprint->project_id)
            ->where(function (Builder $query) use ($sprint): void {
                // Already in this sprint — always a candidate, so it shows checked.
                $query->where('sprint_id', $sprint->id);

                // Undated tasks aren't time-boxed, so they're always selectable.
                $query->orWhereNull('due_date');

                // Plus the project's tasks whose due date falls in the period.
                if ($sprint->start_date !== null || $sprint->end_date !== null) {
                    $query->orWhere(function (Builder $period) use ($sprint): void {
                        $period->whereNotNull('due_date');

                        if ($sprint->start_date !== null) {
                            $period->whereDate('due_date', '>=', $sprint->start_date);
                        }

                        if ($sprint->end_date !== null) {
                            $period->whereDate('due_date', '<=', $sprint->end_date);
                        }
                    });
                }
            })
            ->orderBy('due_date')
            ->orderBy('id')
            ->get(['id', 'title', 'status', 'due_date', 'sprint_id']);
    }
}
