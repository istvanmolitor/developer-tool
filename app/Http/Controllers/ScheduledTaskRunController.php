<?php

namespace App\Http\Controllers;

use App\Enums\PromptRunStatus;
use App\Repositories\Contracts\ProjectRepository;
use App\Repositories\Contracts\ScheduledTaskRepository;
use App\Repositories\Contracts\ScheduledTaskRunRepository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ScheduledTaskRunController extends Controller
{
    /**
     * How many firings the page lists per page.
     */
    private const PER_PAGE = 30;

    /**
     * The sort keys offered on the page mapped to the column and direction they
     * order by. The first key is the default.
     */
    private const SORTS = [
        'newest' => ['id', 'desc'],
        'oldest' => ['id', 'asc'],
    ];

    /**
     * Hungarian labels for the sort keys, in the order they appear.
     *
     * @var array<string, string>
     */
    private const SORT_LABELS = [
        'newest' => 'Legújabb elöl',
        'oldest' => 'Legrégebbi elöl',
    ];

    public function __construct(
        private ScheduledTaskRunRepository $runs,
        private ScheduledTaskRepository $scheduledTasks,
        private ProjectRepository $projects,
    ) {}

    /**
     * The log of every scheduled-task firing — filterable by scheduled task,
     * prompt-run status and project, sortable and paginated: which scheduled task
     * fired, the prompt run it queued (with its project, agent and status) and when.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'scheduled_task' => $request->integer('scheduled_task') ?: null,
            'status' => PromptRunStatus::tryFrom($request->string('status')->toString())?->value,
            'project' => $request->integer('project') ?: null,
        ];

        $sort = $this->resolveSort($request->string('sort')->toString());
        [$sortColumn, $sortDirection] = self::SORTS[$sort];

        return Inertia::render('ScheduledTaskRuns/Index', [
            'runs' => $this->runs->paginateFiltered($filters, $sortColumn, $sortDirection, self::PER_PAGE),
            'filters' => [...$filters, 'sort' => $sort],
            'scheduledTasks' => $this->scheduledTaskOptions(),
            'statuses' => $this->statusOptions(),
            'projects' => $this->projectOptions(),
            'sorts' => $this->sortOptions(),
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
     * Prompt-run statuses with Hungarian labels for the status filter.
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
     * Scheduled tasks for the task filter.
     *
     * @return list<array{id: int, name: string}>
     */
    private function scheduledTaskOptions(): array
    {
        $options = [];

        foreach ($this->scheduledTasks->allForIndex() as $task) {
            $options[] = ['id' => $task->id, 'name' => $task->name];
        }

        return $options;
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
}
