<?php

namespace App\Http\Controllers;

use App\Enums\PromptRunStatus;
use App\Http\Requests\StorePromptRunRequest;
use App\Models\AgentContext;
use App\Models\Project;
use App\Models\PromptRun;
use App\Repositories\Contracts\AgentContextRepository;
use App\Repositories\Contracts\AgentRepository;
use App\Repositories\Contracts\McpToolCallRepository;
use App\Repositories\Contracts\ProjectRepository;
use App\Repositories\Contracts\PromptRunRepository;
use App\Repositories\Contracts\SettingRepository;
use App\Services\ClaudePromptRunner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PromptRunController extends Controller
{
    /**
     * How many runs the prompt page lists per page.
     */
    private const PER_PAGE = 20;

    /**
     * The sort keys offered on the page mapped to the column and direction
     * they order by. The first key is the default.
     */
    private const SORTS = [
        'newest' => ['id', 'desc'],
        'oldest' => ['id', 'asc'],
        'cost' => ['cost_usd', 'desc'],
    ];

    /**
     * Hungarian labels for the sort keys, in the order they appear.
     *
     * @var array<string, string>
     */
    private const SORT_LABELS = [
        'newest' => 'Legújabb elöl',
        'oldest' => 'Legrégebbi elöl',
        'cost' => 'Legdrágább elöl',
    ];

    public function __construct(
        private ClaudePromptRunner $runner,
        private AgentContextRepository $agentContexts,
        private AgentRepository $agents,
        private ProjectRepository $projects,
        private PromptRunRepository $promptRuns,
        private SettingRepository $settings,
        private McpToolCallRepository $mcpToolCalls,
    ) {}

    /**
     * Show every prompt run — filterable by free text, status, project and
     * agent, sortable and paginated — together with the global pause switch.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'status' => PromptRunStatus::tryFrom($request->string('status')->toString())?->value,
            'project' => $request->integer('project') ?: null,
            'agent' => $request->integer('agent') ?: null,
        ];

        $sort = $this->resolveSort($request->string('sort')->toString());
        [$sortColumn, $sortDirection] = self::SORTS[$sort];

        return Inertia::render('PromptRuns/Index', [
            'runs' => $this->promptRuns->paginateFiltered($filters, $sortColumn, $sortDirection, self::PER_PAGE),
            'filters' => [...$filters, 'sort' => $sort],
            'statuses' => $this->statusOptions(),
            'projects' => $this->projectOptions(),
            'agents' => $this->agentOptions(),
            'sorts' => $this->sortOptions(),
            'paused' => $this->settings->flag('pause_prompt_runs'),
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
     * Run statuses with Hungarian labels for the status filter and the badges.
     *
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            fn (PromptRunStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
            PromptRunStatus::cases(),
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

    /**
     * A single run's own page: its details and full answer, together with the MCP
     * tool calls it made. The list leaves these out of its payload — the output
     * can be megabytes long and a run can make many calls — so they live here.
     */
    public function show(PromptRun $promptRun): Response
    {
        $promptRun->load([
            'project:id,name',
            'agent:id,name,avatar_path,updated_at',
            'task:id,title',
        ]);

        return Inertia::render('PromptRuns/Show', [
            'run' => [
                'id' => $promptRun->id,
                'agent_context_id' => $promptRun->agent_context_id,
                'status' => $promptRun->status->value,
                'status_label' => $promptRun->status->label(),
                'exit_code' => $promptRun->exit_code,
                'cost_usd' => $promptRun->cost_usd,
                'prompt' => $promptRun->prompt,
                'output' => $promptRun->output,
                'error_output' => $promptRun->error_output,
                'started_at' => $promptRun->started_at,
                'finished_at' => $promptRun->finished_at,
                'created_at' => $promptRun->created_at,
                'project' => $promptRun->project === null ? null : [
                    'id' => $promptRun->project->id,
                    'name' => $promptRun->project->name,
                ],
                'agent' => $promptRun->agent === null ? null : [
                    'id' => $promptRun->agent->id,
                    'name' => $promptRun->agent->name,
                    'avatar_url' => $promptRun->agent->avatar_url,
                ],
                'task' => $promptRun->task === null ? null : [
                    'id' => $promptRun->task->id,
                    'title' => $promptRun->task->title,
                ],
            ],
            'mcpCalls' => $this->mcpToolCalls->forPromptRun($promptRun->id)
                ->map(fn ($call): array => [
                    'id' => $call->id,
                    'server' => $call->server,
                    'tool' => $call->tool,
                    'status' => $call->status->value,
                    'status_label' => $call->status->label(),
                    'duration_ms' => $call->duration_ms,
                    'created_at' => $call->created_at,
                ])
                ->all(),
        ]);
    }

    public function store(StorePromptRunRequest $request, Project $project): RedirectResponse
    {
        $contextId = $request->validated('agent_context_id');

        if ($contextId !== null) {
            // A chosen conversation goes on in its own context; only the user's
            // own conversations of this project can be continued.
            $context = $this->agentContexts->findOwnedInProject($request->user(), $project, (int) $contextId);
        } else {
            $agentId = $request->validated('agent_id');
            $agent = $agentId !== null ? $this->agents->findOrFail((int) $agentId) : null;

            // A chat continues the latest context of its project, agent and user.
            $context = AgentContext::current($project, $agent, $request->user());
        }

        $this->runner->queueInContext($context, $request->validated('prompt'));

        $this->toast('Prompt sorba állítva.');

        return back();
    }
}
