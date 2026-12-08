<?php

namespace App\Http\Controllers;

use App\Models\AgentContext;
use App\Models\McpToolCall;
use App\Models\PromptRun;
use App\Models\Questionnaire;
use App\Repositories\Contracts\AgentContextRepository;
use App\Repositories\Contracts\AgentRepository;
use App\Repositories\Contracts\ProjectRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgentContextController extends Controller
{
    /**
     * How many contexts the page lists per page.
     */
    private const PER_PAGE = 30;

    /**
     * The sort keys offered on the page mapped to the column and direction they
     * order by. The first key is the default.
     */
    private const SORTS = [
        'active' => ['prompt_runs_max_id', 'desc'],
        'newest' => ['id', 'desc'],
        'oldest' => ['id', 'asc'],
        'busiest' => ['prompt_runs_count', 'desc'],
    ];

    /**
     * Hungarian labels for the sort keys, in the order they appear.
     *
     * @var array<string, string>
     */
    private const SORT_LABELS = [
        'active' => 'Legutóbb aktív elöl',
        'newest' => 'Legújabb elöl',
        'oldest' => 'Legrégebbi elöl',
        'busiest' => 'Legtöbb futás elöl',
    ];

    public function __construct(
        private AgentContextRepository $contexts,
        private ProjectRepository $projects,
        private AgentRepository $agents,
    ) {}

    /**
     * Show every context — a `claude -p` conversation (project, agent, user and
     * claude session) — filterable by free text, project, agent and type (chat
     * or task), sortable and paginated. The large prompt bodies stay out of the
     * list's payload.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'project' => $request->integer('project') ?: null,
            'agent' => $request->integer('agent') ?: null,
            'type' => in_array($request->string('type')->toString(), ['chat', 'task'], true)
                ? $request->string('type')->toString()
                : null,
        ];

        $sort = $this->resolveSort($request->string('sort')->toString());
        [$sortColumn, $sortDirection] = self::SORTS[$sort];

        return Inertia::render('AgentContexts/Index', [
            'contexts' => $this->contexts->paginateFiltered($filters, $sortColumn, $sortDirection, self::PER_PAGE),
            'filters' => [...$filters, 'sort' => $sort],
            'types' => $this->typeOptions(),
            'projects' => $this->projectOptions(),
            'agents' => $this->agentOptions(),
            'sorts' => $this->sortOptions(),
        ]);
    }

    /**
     * A single context's timeline: its prompts and, under each, the MCP tool
     * calls it made and the agent's answer — what happened, in order. The large
     * call arguments and results are fetched per call on demand.
     */
    public function show(AgentContext $agentContext): Response
    {
        $agentContext->load([
            'project:id,name',
            'agent:id,name,avatar_path,updated_at',
            'user:id,name',
            'task:id,title',
            'questionnaires.recipientMailAddress:id,mail',
        ]);
        $agentContext->questionnaires->loadCount('questions');

        $runs = $this->contexts->runsWithCallsFor($agentContext);

        return Inertia::render('AgentContexts/Show', [
            'context' => [
                'id' => $agentContext->id,
                'session_id' => $agentContext->session_id,
                'created_at' => $agentContext->created_at?->toIso8601String(),
                'project' => $agentContext->project
                    ? ['id' => $agentContext->project->id, 'name' => $agentContext->project->name]
                    : null,
                'agent' => $agentContext->agent
                    ? [
                        'id' => $agentContext->agent->id,
                        'name' => $agentContext->agent->name,
                        'avatar_url' => $agentContext->agent->avatar_url,
                    ]
                    : null,
                'user' => $agentContext->user
                    ? ['id' => $agentContext->user->id, 'name' => $agentContext->user->name]
                    : null,
                'task' => $agentContext->task
                    ? ['id' => $agentContext->task->id, 'title' => $agentContext->task->title]
                    : null,
                'runs_count' => $runs->count(),
                'calls_count' => $runs->sum(fn (PromptRun $run): int => $run->mcpToolCalls->count()),
                'total_cost' => (string) $runs->sum(fn (PromptRun $run): float => (float) $run->cost_usd),
            ],
            'questionnaires' => $agentContext->questionnaires->map(fn (Questionnaire $questionnaire): array => [
                'id' => $questionnaire->id,
                'title' => $questionnaire->title,
                'status' => $questionnaire->status->value,
                'status_label' => $questionnaire->status->label(),
                'recipient_email' => $questionnaire->recipientEmail(),
                'questions_count' => $questionnaire->questions_count,
                'sent_at' => $questionnaire->sent_at?->toIso8601String(),
                'answered_at' => $questionnaire->answered_at?->toIso8601String(),
                'approved_at' => $questionnaire->approved_at?->toIso8601String(),
            ])->all(),
            'runs' => $runs->map(fn (PromptRun $run): array => [
                'id' => $run->id,
                'prompt' => $run->prompt,
                'status' => $run->status->value,
                'exit_code' => $run->exit_code,
                'output' => $run->output,
                'error_output' => $run->error_output,
                'cost_usd' => $run->cost_usd,
                // The datetime casts serialize to ISO8601 on their own; calling a
                // Carbon method here trips the static analyser, which types these
                // custom casts as string.
                'created_at' => $run->created_at,
                'started_at' => $run->started_at,
                'finished_at' => $run->finished_at,
                'calls' => $run->mcpToolCalls->map(fn (McpToolCall $call): array => [
                    'id' => $call->id,
                    'server' => $call->server,
                    'tool' => $call->tool,
                    'status' => $call->status->value,
                    'duration_ms' => $call->duration_ms,
                    'created_at' => $call->created_at?->toIso8601String(),
                ])->all(),
            ])->all(),
        ]);
    }

    /**
     * Start a new context from an existing one: same project and agent, a fresh
     * claude session, owned by the current user. The chat goes on in it.
     */
    public function store(Request $request, AgentContext $agentContext): RedirectResponse
    {
        $agentContext->startNew($request->user());

        $this->toast('Új beszélgetés indult.');

        return back();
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
     * Context types with Hungarian labels for the type filter.
     *
     * @return list<array{value: string, label: string}>
     */
    private function typeOptions(): array
    {
        return [
            ['value' => 'chat', 'label' => 'Csevegés'],
            ['value' => 'task', 'label' => 'Feladat'],
        ];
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
