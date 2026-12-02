<?php

namespace App\Repositories\Eloquent;

use App\Enums\TaskLinkType;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TaskLink;
use App\Repositories\Contracts\TaskLinkRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends EloquentRepository<TaskLink>
 */
class EloquentTaskLinkRepository extends EloquentRepository implements TaskLinkRepository
{
    protected function model(): string
    {
        return TaskLink::class;
    }

    public function findBetween(int $sourceTaskId, int $targetTaskId, TaskLinkType $type): ?TaskLink
    {
        return $this->newQuery()
            ->where('source_task_id', $sourceTaskId)
            ->where('target_task_id', $targetTaskId)
            ->where('type', $type->value)
            ->first();
    }

    public function blockerIdsOf(int $taskId): array
    {
        /** @var list<int> */
        return Task::query()
            ->where(fn (Builder $query) => $this->scopeBlockers($query, $taskId))
            ->pluck('id')
            ->all();
    }

    public function unfinishedBlockersOf(Task $task): Collection
    {
        return Task::query()
            ->where(fn (Builder $query) => $this->scopeBlockers($query, $task->id))
            ->whereNotIn('status', [TaskStatus::Done->value, TaskStatus::Closed->value])
            ->get();
    }

    public function tasksWaitingOn(Task $task): Collection
    {
        // The mirror of unfinishedBlockersOf: tasks whose run waits on $task.
        // $task blocks T  → link(source=$task, target=T, blocks)
        // T depends on $task → link(source=T, target=$task, depends_on)
        return Task::query()
            ->where(function (Builder $query) use ($task): void {
                $query
                    ->whereIn('id', TaskLink::query()
                        ->where('source_task_id', $task->id)
                        ->where('type', TaskLinkType::Blocks->value)
                        ->select('target_task_id'))
                    ->orWhereIn('id', TaskLink::query()
                        ->where('target_task_id', $task->id)
                        ->where('type', TaskLinkType::DependsOn->value)
                        ->select('source_task_id'));
            })
            ->get();
    }

    /**
     * Constrain a Task query to the tasks that block task #$taskId:
     *   - sources of a `blocks` link whose target is $taskId, and
     *   - targets of a `depends_on` link whose source is $taskId.
     *
     * @param  Builder<Task>  $query
     */
    private function scopeBlockers(Builder $query, int $taskId): void
    {
        $query
            ->whereIn('id', TaskLink::query()
                ->where('target_task_id', $taskId)
                ->where('type', TaskLinkType::Blocks->value)
                ->select('source_task_id'))
            ->orWhereIn('id', TaskLink::query()
                ->where('source_task_id', $taskId)
                ->where('type', TaskLinkType::DependsOn->value)
                ->select('target_task_id'));
    }
}
