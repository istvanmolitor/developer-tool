<?php

namespace App\Repositories\Contracts;

use App\Models\McpToolCall;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data access for {@see McpToolCall} rows.
 *
 * @extends Repository<McpToolCall>
 */
interface McpToolCallRepository extends Repository
{
    /**
     * The calls a single prompt run made, oldest first, as summary rows (no
     * result body) — the run's details view. Empty when the run made none.
     *
     * @return Collection<int, McpToolCall>
     */
    public function forPromptRun(int $promptRunId): Collection;

    /**
     * Every call matching the filters, with its agent and project loaded — the
     * MCP tool-call list page. The potentially huge `result` column is left out.
     *
     * @param  array{q: string, server: string|null, tool: string|null, status: string|null, project: int|null, agent: int|null}  $filters
     * @param  'asc'|'desc'  $sortDirection
     * @return LengthAwarePaginator<int, McpToolCall>
     */
    public function paginateFiltered(array $filters, string $sortColumn, string $sortDirection, int $perPage): LengthAwarePaginator;

    /**
     * The distinct server names seen in the log, for the server filter.
     *
     * @return list<string>
     */
    public function distinctServers(): array;

    /**
     * The distinct tool names seen in the log, for the tool filter.
     *
     * @return list<string>
     */
    public function distinctTools(): array;
}
