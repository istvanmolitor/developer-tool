<?php

namespace App\Repositories\Eloquent;

use App\Models\Agent;
use App\Models\AgentContext;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\User;
use App\Repositories\Contracts\AgentContextRepository;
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
}
