<?php

namespace App\Repositories\Eloquent;

use App\Models\Agent;
use App\Models\AgentContext;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\User;
use App\Repositories\Contracts\AgentContextRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends EloquentRepository<AgentContext>
 */
class EloquentAgentContextRepository extends EloquentRepository implements AgentContextRepository
{
    protected function model(): string
    {
        return AgentContext::class;
    }

    /**
     * The chat conversations: contexts not bound to a task. A task's own
     * conversation never shows up in a chat list, nor does a chat continue it.
     *
     * @return Builder<AgentContext>
     */
    private function chatQuery(): Builder
    {
        return $this->newQuery()->whereNull('task_id');
    }

    public function findForUser(User $user, int|string $id, array $columns = ['*']): ?AgentContext
    {
        return $this->chatQuery()
            ->where('user_id', $user->id)
            ->whereNotNull('project_id')
            ->find($id, $columns);
    }

    public function currentForUser(Project $project, ?Agent $agent, User $user, array $columns = ['*']): ?AgentContext
    {
        return $this->chatQuery()
            ->where('project_id', $project->id)
            ->where('agent_id', $agent?->id)
            ->where('user_id', $user->id)
            ->latest('id')
            ->first($columns);
    }

    public function recentForUser(User $user, int $limit): Collection
    {
        return $this->chatQuery()
            ->where('user_id', $user->id)
            ->whereHas('project')
            ->whereHas('promptRuns')
            ->with(['project:id,name', 'agent:id,name,avatar_path,updated_at'])
            ->withMax('promptRuns', 'id')
            ->withMax('promptRuns', 'created_at')
            ->addSelect(['title' => PromptRun::query()
                ->select('prompt')
                ->whereColumn('agent_context_id', 'agent_contexts.id')
                ->orderBy('id')
                ->limit(1),
            ])
            ->orderByDesc('prompt_runs_max_id')
            ->limit($limit)
            ->get();
    }

    public function latestPerProjectForAgentUser(Agent $agent, User $user): Collection
    {
        return $this->newQuery()
            ->whereIn('id', $agent->agentContexts()
                ->selectRaw('max(id)')
                ->whereNull('task_id')
                ->where('user_id', $user->id)
                ->whereNotNull('project_id')
                ->groupBy('project_id'))
            ->get(['id', 'project_id', 'session_id', 'created_at']);
    }

    public function latestPerAgentForProjectUser(Project $project, User $user): Collection
    {
        return $this->newQuery()
            ->whereIn('id', $project->agentContexts()
                ->selectRaw('max(id)')
                ->whereNull('task_id')
                ->where('user_id', $user->id)
                ->groupBy('agent_id'))
            ->get(['id', 'agent_id', 'session_id', 'created_at']);
    }

    public function findOwnedInProject(User $user, Project $project, int|string $id): AgentContext
    {
        return $this->chatQuery()
            ->where('user_id', $user->id)
            ->where('project_id', $project->id)
            ->findOrFail((int) $id);
    }

    public function paginateFiltered(array $filters, string $sortColumn, string $sortDirection, int $perPage): LengthAwarePaginator
    {
        return $this->newQuery()
            // A context carries the project, agent, user and (for a task's
            // conversation) task. The agent's columns carry its avatar: the
            // picture's path and the `updated_at` the URL busts on.
            ->with([
                'project:id,name',
                'agent:id,name,avatar_path,updated_at',
                'user:id,name',
                'task:id,title',
            ])
            // How many prompts ran in the context and when it was last active,
            // so the list can show both without loading the runs themselves.
            ->withCount('promptRuns')
            ->withMax('promptRuns', 'id')
            ->withMax('promptRuns', 'created_at')
            // The context's own title: its first prompt, trimmed by the frontend.
            // The prompt can be huge, so only the first row's is pulled.
            ->addSelect(['agent_contexts.*'])
            ->addSelect(['title' => PromptRun::query()
                ->select('prompt')
                ->whereColumn('agent_context_id', 'agent_contexts.id')
                ->orderBy('id')
                ->limit(1),
            ])
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('session_id', 'like', '%'.self::escapeLike($filters['q']).'%')
                ->orWhereHas('promptRuns', fn (Builder $runs) => $runs
                    ->where('prompt', 'like', '%'.self::escapeLike($filters['q']).'%'))))
            ->when($filters['project'] !== null, fn (Builder $query) => $query->where('project_id', $filters['project']))
            ->when($filters['agent'] !== null, fn (Builder $query) => $query->where('agent_id', $filters['agent']))
            // A chat is a context with no task; a task's own conversation has one.
            ->when($filters['type'] === 'chat', fn (Builder $query) => $query->whereNull('task_id'))
            ->when($filters['type'] === 'task', fn (Builder $query) => $query->whereNotNull('task_id'))
            ->orderBy($sortColumn, $sortDirection)
            // Contexts sharing a value (no runs at all, say) still come out in a
            // stable order.
            ->when($sortColumn !== 'id', fn (Builder $query) => $query->orderBy('id', 'desc'))
            ->paginate($perPage)
            ->withQueryString();
    }

    public function runsWithCallsFor(AgentContext $context): Collection
    {
        return $context->promptRuns()
            ->select([
                'id', 'agent_context_id', 'prompt', 'status', 'exit_code',
                'output', 'error_output', 'cost_usd', 'started_at', 'finished_at', 'created_at',
            ])
            // The calls' arguments and results can be large; the timeline lists
            // the calls and fetches a single call's body on demand.
            ->with(['mcpToolCalls' => fn ($query) => $query
                ->select(['id', 'prompt_run_id', 'server', 'tool', 'status', 'duration_ms', 'created_at'])
                ->orderBy('id')])
            ->orderBy('id')
            ->get();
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
