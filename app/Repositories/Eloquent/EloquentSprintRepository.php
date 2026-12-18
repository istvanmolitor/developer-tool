<?php

namespace App\Repositories\Eloquent;

use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\TaskChange;
use App\Repositories\Contracts\SprintRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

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

    public function tasksPaginated(Sprint $sprint, string $sortColumn, string $sortDirection, int $perPage): LengthAwarePaginator
    {
        $direction = $sortDirection === 'asc' ? 'asc' : 'desc';

        return $sprint->tasks()
            ->with('agent:id,name,avatar_path,updated_at')
            ->select('tasks.*')
            // Summed cost and run count of the task's prompt runs, as sortable
            // columns, through the task's agent contexts.
            ->selectSub($this->taskCostSub(), 'cost_usd')
            ->selectSub($this->taskRunCountSub(), 'run_count')
            // Logical (not alphabetical) order for the status/priority sorts.
            ->selectRaw("(CASE tasks.status WHEN 'in_progress' THEN 0 WHEN 'todo' THEN 1 WHEN 'draft' THEN 2 WHEN 'done' THEN 3 WHEN 'closed' THEN 4 ELSE 5 END) as status_rank")
            ->selectRaw("(CASE tasks.priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 WHEN 'low' THEN 2 ELSE 3 END) as priority_rank")
            ->orderBy($sortColumn, $direction)
            // Stable tiebreak so equal values keep a fixed order across pages.
            ->when($sortColumn !== 'id', fn (Builder $query): Builder => $query->orderBy('tasks.id', 'desc'))
            ->paginate($perPage)
            ->withQueryString();
    }

    public function tasksForStats(Sprint $sprint): Collection
    {
        return $sprint->tasks()
            ->get(['id', 'title', 'status', 'agent_id', 'created_at', 'updated_at']);
    }

    public function runsForTimeline(Sprint $sprint): Collection
    {
        return PromptRun::query()
            ->join('agent_contexts', 'agent_contexts.id', '=', 'prompt_runs.agent_context_id')
            ->join('tasks', 'tasks.id', '=', 'agent_contexts.task_id')
            ->where('tasks.sprint_id', $sprint->id)
            ->orderBy('prompt_runs.created_at')
            ->orderBy('prompt_runs.id')
            ->get([
                'prompt_runs.id',
                'prompt_runs.status',
                'prompt_runs.cost_usd',
                'prompt_runs.started_at',
                'prompt_runs.finished_at',
                'prompt_runs.created_at',
                'agent_contexts.agent_id',
                'agent_contexts.task_id',
            ]);
    }

    public function statusChanges(Sprint $sprint): Collection
    {
        return TaskChange::query()
            ->join('tasks', 'tasks.id', '=', 'task_changes.task_id')
            ->where('tasks.sprint_id', $sprint->id)
            ->orderBy('task_changes.created_at')
            ->orderBy('task_changes.id')
            ->get([
                'task_changes.id',
                'task_changes.task_id',
                'task_changes.created_at',
                'task_changes.changes',
            ]);
    }

    /**
     * Correlated subquery: the summed USD cost of the prompt runs that worked on
     * the outer `tasks.id`, through its agent contexts.
     *
     * @return Builder<PromptRun>
     */
    private function taskCostSub(): Builder
    {
        return PromptRun::query()
            ->selectRaw('COALESCE(SUM(prompt_runs.cost_usd), 0)')
            ->join('agent_contexts', 'agent_contexts.id', '=', 'prompt_runs.agent_context_id')
            ->whereColumn('agent_contexts.task_id', 'tasks.id');
    }

    /**
     * Correlated subquery: how many prompt runs worked on the outer `tasks.id`.
     *
     * @return Builder<PromptRun>
     */
    private function taskRunCountSub(): Builder
    {
        return PromptRun::query()
            ->selectRaw('COUNT(*)')
            ->join('agent_contexts', 'agent_contexts.id', '=', 'prompt_runs.agent_context_id')
            ->whereColumn('agent_contexts.task_id', 'tasks.id');
    }
}
