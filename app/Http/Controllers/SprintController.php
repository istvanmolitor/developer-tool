<?php

namespace App\Http\Controllers;

use App\Enums\SprintStatus;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Models\Project;
use App\Models\Sprint;
use App\Repositories\Contracts\SprintRepository;
use App\Services\TaskService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SprintController extends Controller
{
    public function __construct(
        private SprintRepository $sprints,
        private TaskService $tasks,
    ) {}

    public function index(Project $project): Response
    {
        return Inertia::render('Projects/Sprints/Index', [
            'project' => $project,
            'sprints' => $this->sprints->forProjectWithTaskCounts($project),
            'statuses' => $this->statusOptions(),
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

        $this->toast('Sprint létrehozva.');

        return redirect()->route('projects.sprints.index', $project);
    }

    public function edit(Project $project, Sprint $sprint): Response
    {
        return Inertia::render('Projects/Sprints/Edit', [
            'project' => $project,
            'sprint' => $sprint,
            'statuses' => $this->statusOptions(),
            'tasks' => $this->candidateTasks($sprint),
        ]);
    }

    public function update(UpdateSprintRequest $request, Project $project, Sprint $sprint): RedirectResponse
    {
        $data = $request->validated();

        // task_ids drives the sprint membership sync, not the sprint columns.
        $selectedTaskIds = array_values(array_map('intval', $data['task_ids'] ?? []));
        unset($data['task_ids']);

        $this->sprints->update($sprint, $data);
        $this->syncSprintTasks($sprint, $selectedTaskIds);

        $this->toast('Sprint frissítve.');

        return redirect()->route('projects.sprints.index', $project);
    }

    public function destroy(Project $project, Sprint $sprint): RedirectResponse
    {
        // The sprint's tasks keep existing; their sprint_id is nulled by the FK.
        $this->sprints->delete($sprint);

        $this->toast('Sprint törölve.');

        return redirect()->route('projects.sprints.index', $project);
    }

    /**
     * The sprint's candidate tasks as a frontend-ready list: each with its id,
     * title, status (value + label), due date and whether it is currently in
     * this sprint (so the checkbox starts checked).
     *
     * @return list<array{id: int, title: string, status: string, status_label: string, due_date: string|null, assigned: bool}>
     */
    private function candidateTasks(Sprint $sprint): array
    {
        $tasks = [];

        foreach ($this->sprints->candidateTasks($sprint) as $task) {
            $tasks[] = [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status->value,
                'status_label' => $task->status->label(),
                'due_date' => $task->due_date?->toDateString(),
                'assigned' => $task->sprint_id === $sprint->id,
            ];
        }

        return $tasks;
    }

    /**
     * Apply the checkbox selection to the candidate tasks: assign the checked
     * ones to this sprint and clear the sprint from the unchecked ones. Only the
     * candidate set is touched, so tasks outside the period keep their sprint.
     *
     * @param  list<int>  $selectedTaskIds
     */
    private function syncSprintTasks(Sprint $sprint, array $selectedTaskIds): void
    {
        foreach ($this->sprints->candidateTasks($sprint) as $task) {
            $shouldBelong = in_array($task->id, $selectedTaskIds, true);
            $belongs = $task->sprint_id === $sprint->id;

            if ($shouldBelong && ! $belongs) {
                $this->tasks->update($task, ['sprint_id' => $sprint->id]);
            } elseif (! $shouldBelong && $belongs) {
                $this->tasks->update($task, ['sprint_id' => null]);
            }
        }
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
