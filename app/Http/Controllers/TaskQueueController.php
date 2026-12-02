<?php

namespace App\Http\Controllers;

use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Repositories\Contracts\TaskRepository;
use Inertia\Inertia;
use Inertia\Response;

class TaskQueueController extends Controller
{
    public function __construct(
        private TaskRepository $tasks,
    ) {}

    /**
     * The execution queue: auto_run todo/done tasks that are not held and not
     * blocked, in priority order — numbered and paginated — plus the task the
     * system is currently holding (working), if any.
     */
    public function index(): Response
    {
        $held = $this->tasks->heldTask();

        return Inertia::render('Tasks/Queue', [
            'tasks' => $this->tasks->executionQueue(20),
            'held' => $held === null ? null : [
                'id' => $held->id,
                'title' => $held->title,
                'agent' => $held->agent === null ? null : ['name' => $held->agent->name],
                'project' => ['name' => $held->project->name],
            ],
            'priorities' => $this->priorityOptions(),
            'types' => $this->typeOptions(),
        ]);
    }

    /**
     * Priority values with Hungarian labels for the frontend badges.
     *
     * @return list<array{value: string, label: string}>
     */
    private function priorityOptions(): array
    {
        return array_map(
            fn (TaskPriority $priority): array => ['value' => $priority->value, 'label' => $priority->label()],
            TaskPriority::cases(),
        );
    }

    /**
     * Type values with Hungarian labels for the frontend badges.
     *
     * @return list<array{value: string, label: string}>
     */
    private function typeOptions(): array
    {
        return array_map(
            fn (TaskType $type): array => ['value' => $type->value, 'label' => $type->label()],
            TaskType::cases(),
        );
    }
}
