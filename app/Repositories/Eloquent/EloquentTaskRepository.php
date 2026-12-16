<?php

namespace App\Repositories\Eloquent;

use App\Enums\PromptRunStatus;
use App\Enums\TaskLinkType;
use App\Enums\TaskStatus;
use App\Models\Agent;
use App\Models\Project;
use App\Models\Task;
use App\Repositories\Contracts\TaskRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @extends EloquentRepository<Task>
 */
class EloquentTaskRepository extends EloquentRepository implements TaskRepository
{
    protected function model(): string
    {
        return Task::class;
    }

    public function openForAgent(Agent $agent, ?Project $project = null): Collection
    {
        return $this->newQuery()
            ->where('agent_id', $agent->id)
            ->whereNotIn('status', [TaskStatus::Done->value, TaskStatus::Closed->value])
            ->when($project !== null, fn ($query) => $query->where('project_id', $project->id))
            // In-progress before todo; within that, higher priority, then the
            // manual order (position), finally the older task.
            ->orderByRaw("CASE status WHEN 'in_progress' THEN 0 WHEN 'todo' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")
            ->orderBy('position')
            ->orderBy('id')
            ->with('project')
            ->get();
    }

    public function findWithDetails(int|string $id): ?Task
    {
        return $this->newQuery()
            ->with([
                'project',
                'agent',
                'comments.user:id,name',
                'comments.agent:id,name',
                'taskChanges.user:id,name,avatar_path,updated_at',
                'taskChanges.agent:id,name,avatar_path,updated_at',
                'attachments.project',
                'attachments.tasks:id',
                'outgoingLinks.target:id,title,status,project_id',
                'incomingLinks.source:id,title,status,project_id',
            ])
            ->whereKey($id)
            ->first();
    }

    public function findForFocus(int|string $id): ?Task
    {
        return $this->newQuery()
            ->with([
                'project',
                'agent',
                'attachments.project',
                'attachments.tasks:id',
                'outgoingLinks.target:id,title,status,project_id',
                'incomingLinks.source:id,title,status,project_id',
            ])
            ->whereKey($id)
            ->first();
    }

    public function searchWithinProject(Project $project, string $term, ?int $excludeId, int $limit): Collection
    {
        return $this->newQuery()
            ->where('project_id', $project->id)
            ->when($excludeId !== null, fn ($query) => $query->whereKeyNot($excludeId))
            ->when($term !== '', fn ($query) => $query->where('title', 'like', '%'.$term.'%'))
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get(['id', 'title', 'status']);
    }

    public function executionQueue(int $perPage): LengthAwarePaginator
    {
        return $this->executionQueueQuery()
            ->with(['agent:id,name', 'project:id,name'])
            ->paginate($perPage);
    }

    public function nextInQueue(): ?Task
    {
        return $this->executionQueueQuery()
            // Only a task with an assigned agent can actually run.
            ->whereNotNull('agent_id')
            ->with(['project', 'agent'])
            ->first();
    }

    public function hasHeldTask(): bool
    {
        return $this->newQuery()->whereNotNull('held_by_agent_id')->exists();
    }

    public function releaseStaleHolds(): int
    {
        // Self-healing: a task should only stay held while a run for it is
        // pending or running. If a hold outlived its run (a missed
        // onRunFinished — worker restart, crash, stale code), release it so the
        // queue never stalls permanently.
        return $this->newQuery()
            ->whereNotNull('held_by_agent_id')
            ->whereNotExists(function (QueryBuilder $sub): void {
                $sub->from('prompt_runs as pr')
                    ->join('agent_contexts as ac', 'ac.id', '=', 'pr.agent_context_id')
                    ->whereColumn('ac.task_id', 'tasks.id')
                    ->whereIn('pr.status', [PromptRunStatus::Pending->value, PromptRunStatus::Running->value]);
            })
            ->update(['held_by_agent_id' => null]);
    }

    public function heldTask(): ?Task
    {
        return $this->newQuery()
            ->whereNotNull('held_by_agent_id')
            ->with(['agent:id,name', 'project:id,name'])
            ->first();
    }

    /**
     * The shared execution-queue filter and ordering: auto_run todo/done tasks
     * that are not held and not blocked by an unfinished task, highest priority
     * first (then oldest first). Callers add their own eager loads / limit.
     *
     * @return Builder<Task>
     */
    private function executionQueueQuery(): Builder
    {
        return $this->newQuery()
            // Held tasks are being worked right now — out of the queue.
            ->whereNull('held_by_agent_id')
            ->whereIn('status', [TaskStatus::Todo->value, TaskStatus::Done->value])
            ->where('auto_run', true)
            ->where(fn (Builder $query) => $this->whereNotBlocked($query))
            // Végrehajtási sorrend: fontosság szerint, azonos prioritáson belül
            // a legrégebbi elöl.
            ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * Exclude tasks that have an unfinished blocker, mirroring
     * {@see EloquentTaskLinkRepository::scopeBlockers()}: a blocker is the
     * source of a `blocks` link whose target is the task, or the target of a
     * `depends_on` link whose source is the task — counted only while the
     * blocker itself is not done/closed.
     *
     * @param  Builder<Task>  $query
     */
    private function whereNotBlocked(Builder $query): void
    {
        $open = [TaskStatus::Done->value, TaskStatus::Closed->value];

        $query
            ->whereNotExists(function (QueryBuilder $sub) use ($open): void {
                $sub->from('task_links as tl')
                    ->join('tasks as blocker', 'blocker.id', '=', 'tl.source_task_id')
                    ->whereColumn('tl.target_task_id', 'tasks.id')
                    ->where('tl.type', TaskLinkType::Blocks->value)
                    ->whereNotIn('blocker.status', $open);
            })
            ->whereNotExists(function (QueryBuilder $sub) use ($open): void {
                $sub->from('task_links as tl')
                    ->join('tasks as blocker', 'blocker.id', '=', 'tl.target_task_id')
                    ->whereColumn('tl.source_task_id', 'tasks.id')
                    ->where('tl.type', TaskLinkType::DependsOn->value)
                    ->whereNotIn('blocker.status', $open);
            });
    }

    public function dashboardCounts(): array
    {
        $finished = [TaskStatus::Done->value, TaskStatus::Closed->value];

        return [
            'total' => $this->newQuery()->count(),
            'in_progress' => $this->newQuery()->where('status', TaskStatus::InProgress)->count(),
            'open' => $this->newQuery()->whereNotIn('status', $finished)->count(),
            'done' => $this->newQuery()->whereIn('status', $finished)->count(),
        ];
    }
}
