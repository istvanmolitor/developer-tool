<?php

namespace App\Http\Controllers;

use App\Enums\McpToolCallStatus;
use App\Models\McpToolCall;
use App\Repositories\Contracts\AgentRepository;
use App\Repositories\Contracts\McpToolCallRepository;
use App\Repositories\Contracts\ProjectRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class McpToolCallController extends Controller
{
    /**
     * How many calls the page lists per page.
     */
    private const PER_PAGE = 30;

    /**
     * The sort keys offered on the page mapped to the column and direction
     * they order by. The first key is the default.
     */
    private const SORTS = [
        'newest' => ['id', 'desc'],
        'oldest' => ['id', 'asc'],
        'slowest' => ['duration_ms', 'desc'],
    ];

    /**
     * Hungarian labels for the sort keys, in the order they appear.
     *
     * @var array<string, string>
     */
    private const SORT_LABELS = [
        'newest' => 'Legújabb elöl',
        'oldest' => 'Legrégebbi elöl',
        'slowest' => 'Leglassabb elöl',
    ];

    public function __construct(
        private McpToolCallRepository $calls,
        private ProjectRepository $projects,
        private AgentRepository $agents,
    ) {}

    /**
     * Show every logged MCP tool call — filterable by free text, server, tool,
     * status, project and agent, sortable and paginated. The list leaves the
     * (potentially large) result out of its payload.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'server' => $request->string('server')->toString() ?: null,
            'tool' => $request->string('tool')->toString() ?: null,
            'status' => McpToolCallStatus::tryFrom($request->string('status')->toString())?->value,
            'project' => $request->integer('project') ?: null,
            'agent' => $request->integer('agent') ?: null,
        ];

        $sort = $this->resolveSort($request->string('sort')->toString());
        [$sortColumn, $sortDirection] = self::SORTS[$sort];

        return Inertia::render('McpToolCalls/Index', [
            'calls' => $this->calls->paginateFiltered($filters, $sortColumn, $sortDirection, self::PER_PAGE),
            'filters' => [...$filters, 'sort' => $sort],
            'servers' => $this->calls->distinctServers(),
            'tools' => $this->calls->distinctTools(),
            'statuses' => $this->statusOptions(),
            'projects' => $this->projectOptions(),
            'agents' => $this->agentOptions(),
            'sorts' => $this->sortOptions(),
        ]);
    }

    /**
     * The large fields of a single call — arguments, result and error — as JSON
     * for the details modal. The list leaves them out of its payload.
     */
    public function show(McpToolCall $mcpToolCall): JsonResponse
    {
        return response()->json([
            'id' => $mcpToolCall->id,
            'arguments' => $mcpToolCall->arguments,
            'result' => $mcpToolCall->result,
            'error_message' => $mcpToolCall->error_message,
        ]);
    }

    private function resolveSort(string $sort): string
    {
        return array_key_exists($sort, self::SORTS) ? $sort : array_key_first(self::SORTS);
    }

    /**
     * Sort keys with Hungarian labels for the frontend select.
     *
     * @return list<array{value: string, label: string}>
     */
    private function sortOptions(): array
    {
        return array_map(
            fn (string $key, string $label): array => ['value' => $key, 'label' => $label],
            array_keys(self::SORT_LABELS),
            array_values(self::SORT_LABELS),
        );
    }

    /**
     * Call statuses with Hungarian labels for the status filter and the badges.
     *
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            fn (McpToolCallStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
            McpToolCallStatus::cases(),
        );
    }

    /**
     * Projects for the project filter.
     *
     * @return list<array{id: int, name: string}>
     */
    private function projectOptions(): array
    {
        $options = [];

        foreach ($this->projects->allOrderedByName(['id', 'name']) as $project) {
            $options[] = ['id' => $project->id, 'name' => $project->name];
        }

        return $options;
    }

    /**
     * Agents for the agent filter.
     *
     * @return list<array{id: int, name: string}>
     */
    private function agentOptions(): array
    {
        $options = [];

        foreach ($this->agents->allOrderedByName(['id', 'name']) as $agent) {
            $options[] = ['id' => $agent->id, 'name' => $agent->name];
        }

        return $options;
    }
}
