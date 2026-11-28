<?php

namespace App\Repositories\Contracts;

use App\Models\PromptRun;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data access for {@see PromptRun} rows.
 *
 * @extends Repository<PromptRun>
 */
interface PromptRunRepository extends Repository
{
    /**
     * How many runs are still waiting in the queue.
     */
    public function pendingCount(): int;

    /**
     * Every run matching the filters, with its project and agent loaded — the
     * prompt list page.
     *
     * @param  array{q: string, project: int|null, agent: int|null, status: string|null}  $filters
     * @param  'asc'|'desc'  $sortDirection
     * @return LengthAwarePaginator<int, PromptRun>
     */
    public function paginateFiltered(array $filters, string $sortColumn, string $sortDirection, int $perPage): LengthAwarePaginator;

    /**
     * Discard every run still waiting in the queue. Returns how many were removed.
     */
    public function deletePending(): int;

    /**
     * The runs executing right now, oldest first, with their project and agent
     * loaded — the dashboard's "running" list.
     *
     * @return Collection<int, PromptRun>
     */
    public function running(): Collection;

    /**
     * The next runs the worker will pick up, in queue order, with their project
     * and agent loaded — the dashboard's "queued" list.
     *
     * @return Collection<int, PromptRun>
     */
    public function queued(int $limit): Collection;

    /**
     * What the runs started since the given moment have cost (the USD reported
     * by `claude -p`) and how many there were — the dashboard's spending box.
     *
     * @return array{cost: float, runs: int}
     */
    public function usageSince(CarbonInterface $since): array;

    /**
     * A single run with its agent and project (including path), for the
     * get-prompt-run MCP tool.
     */
    public function findForStatusView(int|string $id): ?PromptRun;

    /**
     * A single run with its agent and project, for resolving the acting agent
     * and project of a messaging MCP call.
     */
    public function findWithAgentAndProject(int|string $id): ?PromptRun;

    /**
     * A single run with its agent context, for resolving the task-server's
     * current agent and project.
     */
    public function findWithContext(int|string $id): ?PromptRun;
}
