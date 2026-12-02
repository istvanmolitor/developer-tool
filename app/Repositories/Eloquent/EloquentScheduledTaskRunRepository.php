<?php

namespace App\Repositories\Eloquent;

use App\Models\ScheduledTaskRun;
use App\Repositories\Contracts\ScheduledTaskRunRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends EloquentRepository<ScheduledTaskRun>
 */
class EloquentScheduledTaskRunRepository extends EloquentRepository implements ScheduledTaskRunRepository
{
    protected function model(): string
    {
        return ScheduledTaskRun::class;
    }

    public function paginateFiltered(array $filters, string $sortColumn, string $sortDirection, int $perPage): LengthAwarePaginator
    {
        return $this->newQuery()
            ->with([
                'scheduledTask:id,name',
                'promptRun:id,agent_context_id,status,created_at',
                'promptRun.project:id,name',
                'promptRun.agent:id,name,avatar_path,updated_at',
            ])
            ->when($filters['scheduled_task'] !== null, fn (Builder $query) => $query->where('scheduled_task_id', $filters['scheduled_task']))
            // The prompt run's status, and its project (the run's context), so filter through the run.
            ->when($filters['status'] !== null, fn (Builder $query) => $query->whereHas(
                'promptRun',
                fn (Builder $run) => $run->where('status', $filters['status']),
            ))
            ->when($filters['project'] !== null, fn (Builder $query) => $query->whereHas(
                'promptRun.agentContext',
                fn (Builder $context) => $context->where('project_id', $filters['project']),
            ))
            ->orderBy($sortColumn, $sortDirection === 'asc' ? 'asc' : 'desc')
            // A stable tiebreaker when the sort column is not the id itself.
            ->when($sortColumn !== 'id', fn (Builder $query) => $query->orderBy('id', 'desc'))
            ->paginate($perPage)
            ->withQueryString();
    }
}
