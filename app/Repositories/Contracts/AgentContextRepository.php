<?php

namespace App\Repositories\Contracts;

use App\Models\Agent;
use App\Models\AgentContext;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\User;
use App\Repositories\Eloquent\EloquentRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data access for {@see AgentContext} rows.
 *
 * The model's own start()/current()/startNew() factory methods create and
 * continue contexts; this repository owns the read-side lookups built on top
 * of {@see EloquentRepository::newQuery()}.
 *
 * @extends Repository<AgentContext>
 */
interface AgentContextRepository extends Repository
{
    /**
     * A context owned by the user that has a project, by id — the one the
     * dashboard chat may resume.
     *
     * @param  array<int, string>  $columns
     */
    public function findForUser(User $user, int|string $id, array $columns = ['*']): ?AgentContext;

    /**
     * The user's latest context for a project and agent, if any — the chat
     * continues this one, or starts a new one.
     *
     * @param  array<int, string>  $columns
     */
    public function currentForUser(Project $project, ?Agent $agent, User $user, array $columns = ['*']): ?AgentContext;

    /**
     * The user's latest conversations that have a message, most recently
     * active first, titled by their first prompt — the dashboard's conversation
     * switcher.
     *
     * @return Collection<int, AgentContext>
     */
    public function recentForUser(User $user, int $limit): Collection;

    /**
     * The agent's latest context per project for the given user — the
     * conversations the agent's profile page offers to resume.
     *
     * @return Collection<int, AgentContext>
     */
    public function latestPerProjectForAgentUser(Agent $agent, User $user): Collection;

    /**
     * The latest context per agent (including the agent-less plain claude
     * conversation) for the given project and user — the conversations the
     * project's chat continues once an agent is picked.
     *
     * @return Collection<int, AgentContext>
     */
    public function latestPerAgentForProjectUser(Project $project, User $user): Collection;

    /**
     * A context owned by the user within the given project, or throw — a
     * chosen conversation a new prompt is queued into.
     */
    public function findOwnedInProject(User $user, Project $project, int|string $id): AgentContext;

    /**
     * Every context matching the filters, with its project, agent, user and task
     * loaded, its run count and last activity computed, and its first prompt as a
     * title — the contexts list page. The large prompt bodies are left out.
     *
     * @param  array{q: string, project: int|null, agent: int|null, type: string|null}  $filters
     * @param  'asc'|'desc'  $sortDirection
     * @return LengthAwarePaginator<int, AgentContext>
     */
    public function paginateFiltered(array $filters, string $sortColumn, string $sortDirection, int $perPage): LengthAwarePaginator;

    /**
     * The runs of a single context, oldest first, each with the MCP tool calls it
     * made eager-loaded (metadata only) — the context's show-page timeline. The
     * calls' large arguments and results are left out; they are fetched per call
     * on demand.
     *
     * @return Collection<int, PromptRun>
     */
    public function runsWithCallsFor(AgentContext $context): Collection;
}
