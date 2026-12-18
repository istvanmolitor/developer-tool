<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Task;
use App\Services\TaskService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assigning a project's tasks to a sprint on a dedicated, full screen: every
 * task of the project (not just the sprint's period), searchable and paginated,
 * with per-row toggles that persist immediately and server-side bulk actions
 * that act on the whole filtered set — not only the visible page.
 */
class SprintTaskController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private TaskService $tasks) {}

    public function index(Request $request, Project $project, Sprint $sprint): Response
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'status' => TaskStatus::tryFrom($request->string('status')->toString())?->value,
        ];

        $tasks = $this->filtered($project, $filters)
            ->with('sprint:id,name')
            ->orderBy('position')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Task $task): array => $this->row($task, $sprint));

        return Inertia::render('Projects/Sprints/AssignTasks', [
            'project' => $project,
            'sprint' => [
                'id' => $sprint->id,
                'name' => $sprint->name,
                'status_label' => $sprint->status->label(),
                'start_date' => $sprint->start_date?->toDateString(),
                'end_date' => $sprint->end_date?->toDateString(),
            ],
            'tasks' => $tasks,
            'filters' => $filters,
            'statuses' => $this->statusOptions(),
            'assigned_count' => $sprint->tasks()->count(),
            'matching_count' => $this->filtered($project, $filters)->count(),
        ]);
    }

    /**
     * Toggle one task's membership in the sprint. Persisted immediately, so the
     * checkbox never silently loses a change.
     */
    public function update(Request $request, Project $project, Sprint $sprint): RedirectResponse
    {
        $data = $request->validate([
            'task_id' => ['required', 'integer', Rule::exists('tasks', 'id')->where('project_id', $project->id)],
            'assigned' => ['required', 'boolean'],
        ]);

        /** @var Task $task */
        $task = $project->tasks()->findOrFail($data['task_id']);
        $this->tasks->setSprint($task, $data['assigned'] ? $sprint->id : null);

        return back();
    }

    /**
     * A bulk action over the whole filtered set (not just the current page):
     * assign every matching task to the sprint, or clear the sprint entirely.
     */
    public function bulk(Request $request, Project $project, Sprint $sprint): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['assign', 'clear'])],
            'q' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
        ]);

        if ($data['action'] === 'clear') {
            $removed = $this->tasks->clearSprint($sprint);
            $this->toast($removed.' feladat eltávolítva a sprintből.');

            return back();
        }

        $filters = [
            'q' => trim((string) ($data['q'] ?? '')),
            'status' => TaskStatus::tryFrom((string) ($data['status'] ?? ''))?->value,
        ];

        $ids = $this->filtered($project, $filters)->pluck('id')->all();
        $assigned = $this->tasks->assignTasksToSprint($project, $sprint, $ids);
        $this->toast($assigned.' feladat hozzáadva a sprinthez.');

        return back();
    }

    /**
     * The project's tasks narrowed by the free-text title and status filters.
     *
     * @param  array{q: string, status: string|null}  $filters
     * @return HasMany<Task, Project>
     */
    private function filtered(Project $project, array $filters): HasMany
    {
        $query = $project->tasks();

        if ($filters['q'] !== '') {
            $query->where('title', 'like', '%'.$this->escapeLike($filters['q']).'%');
        }

        if ($filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }

        return $query;
    }

    /**
     * One row of the assignment list: the task with its labels, whether it is in
     * this sprint, and — when it belongs to a different sprint — which one (so the
     * user knows assigning will move it).
     *
     * @return array{
     *     id: int, title: string, status: string, status_label: string,
     *     priority: string, priority_label: string, due_date: string|null,
     *     in_sprint: bool, other_sprint: array{id: int, name: string}|null
     * }
     */
    private function row(Task $task, Sprint $sprint): array
    {
        $inSprint = $task->sprint_id === $sprint->id;

        return [
            'id' => $task->id,
            'title' => $task->title,
            'status' => $task->status->value,
            'status_label' => $task->status->label(),
            'priority' => $task->priority->value,
            'priority_label' => $task->priority->label(),
            'due_date' => $task->due_date?->toDateString(),
            'in_sprint' => $inSprint,
            'other_sprint' => (! $inSprint && $task->sprint !== null)
                ? ['id' => $task->sprint->id, 'name' => $task->sprint->name]
                : null,
        ];
    }

    /**
     * Neutralise the wildcards of a LIKE pattern so a title containing "%" or "_"
     * is matched literally.
     */
    private function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }

    /**
     * Status values with Hungarian labels for the status filter.
     *
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            fn (TaskStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
            TaskStatus::cases(),
        );
    }
}
