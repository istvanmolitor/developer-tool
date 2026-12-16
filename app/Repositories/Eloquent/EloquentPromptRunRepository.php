<?php

namespace App\Repositories\Eloquent;

use App\Enums\PromptRunStatus;
use App\Models\PromptRun;
use App\Repositories\Contracts\PromptRunRepository;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends EloquentRepository<PromptRun>
 */
class EloquentPromptRunRepository extends EloquentRepository implements PromptRunRepository
{
    protected function model(): string
    {
        return PromptRun::class;
    }

    public function pendingCount(): int
    {
        return $this->newQuery()->where('status', PromptRunStatus::Pending)->count();
    }

    public function paginateFiltered(array $filters, string $sortColumn, string $sortDirection, int $perPage): LengthAwarePaginator
    {
        return $this->newQuery()
            // The agent's columns carry its avatar: the picture's path and the
            // `updated_at` the cache-busting URL is built from.
            ->with(['project:id,name', 'agent:id,name,avatar_path,updated_at', 'task:id,title'])
            // The output of a run can be megabytes long; the list never shows it.
            ->select(['id', 'agent_context_id', 'prompt', 'status', 'exit_code', 'cost_usd', 'started_at', 'finished_at', 'created_at'])
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where('prompt', 'like', '%'.self::escapeLike($filters['q']).'%'))
            ->when($filters['status'] !== null, fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['project'] !== null, fn (Builder $query) => $query->whereHas(
                'agentContext',
                fn (Builder $context) => $context->where('project_id', $filters['project']),
            ))
            ->when($filters['agent'] !== null, fn (Builder $query) => $query->whereHas(
                'agentContext',
                fn (Builder $context) => $context->where('agent_id', $filters['agent']),
            ))
            ->orderBy($sortColumn, $sortDirection)
            // Runs sharing a value (the same second, or no cost at all) still
            // come out in a stable order.
            ->when($sortColumn !== 'id', fn (Builder $query) => $query->orderBy('id', 'desc'))
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Neutralise the wildcards of a LIKE pattern, so a prompt containing "%"
     * or "_" is searched for literally.
     */
    private static function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }

    public function running(): Collection
    {
        return $this->runsWithStatus(PromptRunStatus::Running)
            ->orderBy('started_at')
            ->get();
    }

    public function queued(int $limit): Collection
    {
        return $this->runsWithStatus(PromptRunStatus::Pending)
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function usageSince(CarbonInterface $since): array
    {
        $usage = $this->newQuery()
            ->where('created_at', '>=', $since)
            ->selectRaw('COALESCE(SUM(cost_usd), 0) as total_cost, COUNT(*) as run_count')
            ->first();

        return [
            'cost' => (float) ($usage?->getAttribute('total_cost') ?? 0),
            'runs' => (int) ($usage?->getAttribute('run_count') ?? 0),
        ];
    }

    public function findForStatusView(int|string $id): ?PromptRun
    {
        return $this->newQuery()
            ->with(['agent:id,name', 'project:id,name,path'])
            ->find($id);
    }

    public function findWithAgentAndProject(int|string $id): ?PromptRun
    {
        return $this->newQuery()
            ->with(['agent', 'project'])
            ->find($id);
    }

    public function findWithContext(int|string $id): ?PromptRun
    {
        return $this->newQuery()
            ->with('agentContext')
            ->find($id);
    }

    public function lastFinishedAtForAgentOnTask(int $taskId, int $agentId): ?CarbonInterface
    {
        $finishedAt = $this->newQuery()
            ->where('status', PromptRunStatus::Completed)
            ->whereNotNull('finished_at')
            ->whereHas('agentContext', fn (Builder $context) => $context
                ->where('task_id', $taskId)
                ->where('agent_id', $agentId))
            ->max('finished_at');

        return $finishedAt === null ? null : \Illuminate\Support\Carbon::parse($finishedAt);
    }

    /**
     * @return Builder<PromptRun>
     */
    private function runsWithStatus(PromptRunStatus $status): Builder
    {
        return $this->newQuery()
            ->where('status', $status)
            ->with(['project:id,name', 'agent:id,name', 'task:id,title'])
            ->select(['id', 'agent_context_id', 'prompt', 'status', 'started_at', 'created_at']);
    }
}
