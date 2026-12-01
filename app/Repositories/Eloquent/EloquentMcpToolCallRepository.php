<?php

namespace App\Repositories\Eloquent;

use App\Models\McpToolCall;
use App\Repositories\Contracts\McpToolCallRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends EloquentRepository<McpToolCall>
 */
class EloquentMcpToolCallRepository extends EloquentRepository implements McpToolCallRepository
{
    protected function model(): string
    {
        return McpToolCall::class;
    }

    public function paginateFiltered(array $filters, string $sortColumn, string $sortDirection, int $perPage): LengthAwarePaginator
    {
        return $this->newQuery()
            // The run carries the agent and project; its own select stays narrow
            // (its prompt and output can be huge). The agent's columns carry its
            // avatar: the picture's path and the `updated_at` the URL busts on.
            ->with([
                'promptRun:id,agent_context_id',
                'promptRun.agent:id,name,avatar_path,updated_at',
                'promptRun.project:id,name',
            ])
            // The result of a call can be large; the list never shows it.
            ->select(['id', 'prompt_run_id', 'server', 'tool', 'status', 'duration_ms', 'created_at'])
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('tool', 'like', '%'.self::escapeLike($filters['q']).'%')
                ->orWhere('server', 'like', '%'.self::escapeLike($filters['q']).'%')
                ->orWhere('arguments', 'like', '%'.self::escapeLike($filters['q']).'%')))
            ->when($filters['server'] !== null, fn (Builder $query) => $query->where('server', $filters['server']))
            ->when($filters['tool'] !== null, fn (Builder $query) => $query->where('tool', $filters['tool']))
            ->when($filters['status'] !== null, fn (Builder $query) => $query->where('status', $filters['status']))
            // Project and agent are the run's context, so filter through the run.
            ->when($filters['project'] !== null, fn (Builder $query) => $query->whereHas(
                'promptRun.agentContext',
                fn (Builder $context) => $context->where('project_id', $filters['project']),
            ))
            ->when($filters['agent'] !== null, fn (Builder $query) => $query->whereHas(
                'promptRun.agentContext',
                fn (Builder $context) => $context->where('agent_id', $filters['agent']),
            ))
            ->orderBy($sortColumn, $sortDirection)
            // Calls sharing a value (the same second, or no duration at all) still
            // come out in a stable order.
            ->when($sortColumn !== 'id', fn (Builder $query) => $query->orderBy('id', 'desc'))
            ->paginate($perPage)
            ->withQueryString();
    }

    public function forPromptRun(int $promptRunId): Collection
    {
        return $this->newQuery()
            ->where('prompt_run_id', $promptRunId)
            // The result body can be large; the run's details view only lists
            // which tools were called, not what they returned.
            ->select(['id', 'prompt_run_id', 'server', 'tool', 'status', 'duration_ms', 'created_at'])
            ->orderBy('id')
            ->get();
    }

    public function distinctServers(): array
    {
        /** @var list<string> $servers */
        $servers = $this->newQuery()
            ->distinct()
            ->orderBy('server')
            ->pluck('server')
            ->all();

        return $servers;
    }

    public function distinctTools(): array
    {
        /** @var list<string> $tools */
        $tools = $this->newQuery()
            ->distinct()
            ->orderBy('tool')
            ->pluck('tool')
            ->all();

        return $tools;
    }

    /**
     * Neutralise the wildcards of a LIKE pattern, so a term containing "%"
     * or "_" is searched for literally.
     */
    private static function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }
}
