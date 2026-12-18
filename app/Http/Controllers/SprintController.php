<?php

namespace App\Http\Controllers;

use App\Enums\SprintStatus;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Task;
use App\Repositories\Contracts\SprintRepository;
use App\Services\SprintStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SprintController extends Controller
{
    /**
     * How many tasks a page of the sprint detail task list holds.
     */
    private const PER_PAGE = 20;

    /**
     * The task-list sort keys offered on the detail view mapped to the column
     * (real or aliased, see {@see EloquentSprintRepository::tasksPaginated()})
     * and direction they order by. The first key is the default.
     */
    private const SORTS = [
        'newest' => ['created_at', 'desc'],
        'oldest' => ['created_at', 'asc'],
        'status' => ['status_rank', 'asc'],
        'priority' => ['priority_rank', 'asc'],
        'due' => ['due_date', 'asc'],
        'cost' => ['cost_usd', 'desc'],
        'runs' => ['run_count', 'desc'],
        'title' => ['title', 'asc'],
    ];

    /**
     * Hungarian labels for the sort keys, in the order they appear.
     *
     * @var array<string, string>
     */
    private const SORT_LABELS = [
        'newest' => 'Legújabb elöl',
        'oldest' => 'Legrégebbi elöl',
        'status' => 'Státusz szerint',
        'priority' => 'Prioritás szerint',
        'due' => 'Határidő szerint',
        'cost' => 'Költség szerint',
        'runs' => 'Futások szerint',
        'title' => 'Cím szerint (A–Z)',
    ];

    public function __construct(
        private SprintRepository $sprints,
    ) {}

    public function index(Project $project): Response
    {
        return Inertia::render('Projects/Sprints/Index', [
            'project' => $project,
            'sprints' => $this->sprints->forProjectWithTaskCounts($project),
            'statuses' => $this->statusOptions(),
        ]);
    }

    /**
     * Sprint detail — the tasks: a sortable, paginated list of the sprint's
     * tasks, each with its assignee, USD cost and run count.
     */
    public function show(Request $request, Project $project, Sprint $sprint, SprintStats $stats): Response
    {
        $sort = $this->resolveSort($request->string('sort')->toString());
        [$sortColumn, $sortDirection] = self::SORTS[$sort];

        $tasks = $this->sprints
            ->tasksPaginated($sprint, $sortColumn, $sortDirection, self::PER_PAGE)
            ->through(fn (Task $task): array => $this->taskRow($task));

        return Inertia::render('Projects/Sprints/Show', [
            'project' => $project,
            'sprint' => $this->sprintPayload($sprint),
            'summary' => $stats->summary($sprint),
            'tasks' => $tasks,
            'sorts' => $this->sortOptions(),
            'filters' => ['sort' => $sort],
        ]);
    }

    /**
     * Sprint detail — the timeline: how development progressed over time
     * (burndown + daily activity) plus a chronological event feed.
     */
    public function timeline(Project $project, Sprint $sprint, SprintStats $stats): Response
    {
        return Inertia::render('Projects/Sprints/Timeline', [
            'project' => $project,
            'sprint' => $this->sprintPayload($sprint),
            'summary' => $stats->summary($sprint),
            'burndown' => $stats->burndown($sprint),
            'activity' => $stats->activity($sprint),
            'feed' => $stats->feed($sprint),
        ]);
    }

    /**
     * Sprint detail — the economics: the sprint's AI cost broken down by task
     * and by agent, with the derived headline figures (USD).
     */
    public function economics(Project $project, Sprint $sprint, SprintStats $stats): Response
    {
        return Inertia::render('Projects/Sprints/Economics', [
            'project' => $project,
            'sprint' => $this->sprintPayload($sprint),
            'summary' => $stats->summary($sprint),
            'economics' => $stats->economics($sprint),
            'activity' => $stats->activity($sprint),
        ]);
    }

    /**
     * Sprint detail — the agents: each agent's work on the sprint aggregated
     * (runs, outcomes, tasks touched, active time, spend, last activity).
     */
    public function agents(Project $project, Sprint $sprint, SprintStats $stats): Response
    {
        return Inertia::render('Projects/Sprints/Agents', [
            'project' => $project,
            'sprint' => $this->sprintPayload($sprint),
            'summary' => $stats->summary($sprint),
            'agents' => $stats->agents($sprint),
        ]);
    }

    public function create(Project $project): Response
    {
        return Inertia::render('Projects/Sprints/Create', [
            'project' => $project,
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function store(StoreSprintRequest $request, Project $project): RedirectResponse
    {
        // project_id is guarded, so compose the sprint through the relation.
        $sprint = $project->sprints()->make($request->validated());
        $this->sprints->save($sprint);

        $this->toast('Sprint létrehozva. Rendeld hozzá a feladatokat.');

        // Straight to the dedicated assignment screen so the tasks can be added.
        return redirect()->route('projects.sprints.assign', [$project, $sprint]);
    }

    public function edit(Project $project, Sprint $sprint): Response
    {
        // Task assignment lives on its own screen (projects.sprints.assign);
        // this form only edits the sprint's own fields.
        return Inertia::render('Projects/Sprints/Edit', [
            'project' => $project,
            'sprint' => $sprint,
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function update(UpdateSprintRequest $request, Project $project, Sprint $sprint): RedirectResponse
    {
        $this->sprints->update($sprint, $request->validated());

        $this->toast('Sprint frissítve.');

        return redirect()->route('projects.sprints.show', [$project, $sprint]);
    }

    public function destroy(Project $project, Sprint $sprint): RedirectResponse
    {
        // The sprint's tasks keep existing; their sprint_id is nulled by the FK.
        $this->sprints->delete($sprint);

        $this->toast('Sprint törölve.');

        return redirect()->route('projects.sprints.index', $project);
    }

    /**
     * One row of the detail task list: the task with its assignee, status and
     * priority labels, and the subquery cost/run-count columns.
     *
     * @return array{
     *     id: int, title: string, status: string, status_label: string,
     *     priority: string, priority_label: string, due_date: string|null,
     *     agent: array{id: int, name: string, avatar_url: string|null}|null,
     *     cost_usd: float, run_count: int
     * }
     */
    private function taskRow(Task $task): array
    {
        return [
            'id' => $task->id,
            'title' => $task->title,
            'status' => $task->status->value,
            'status_label' => $task->status->label(),
            'priority' => $task->priority->value,
            'priority_label' => $task->priority->label(),
            'due_date' => $task->due_date?->toDateString(),
            'agent' => $task->agent === null ? null : [
                'id' => $task->agent->id,
                'name' => $task->agent->name,
                'avatar_url' => $task->agent->avatar_url,
            ],
            'cost_usd' => (float) $task->getAttribute('cost_usd'),
            'run_count' => (int) $task->getAttribute('run_count'),
        ];
    }

    /**
     * The sprint as a frontend-ready payload: its columns plus the Hungarian
     * status label and plain Y-m-d dates.
     *
     * @return array{
     *     id: int, name: string, goal: string|null, status: string,
     *     status_label: string, start_date: string|null, end_date: string|null
     * }
     */
    private function sprintPayload(Sprint $sprint): array
    {
        return [
            'id' => $sprint->id,
            'name' => $sprint->name,
            'goal' => $sprint->goal,
            'status' => $sprint->status->value,
            'status_label' => $sprint->status->label(),
            'start_date' => $sprint->start_date?->toDateString(),
            'end_date' => $sprint->end_date?->toDateString(),
        ];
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
     * Status values with Hungarian labels for the frontend selects.
     *
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            fn (SprintStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
            SprintStatus::cases(),
        );
    }
}
