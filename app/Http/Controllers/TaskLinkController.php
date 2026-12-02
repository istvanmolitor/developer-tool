<?php

namespace App\Http\Controllers;

use App\Enums\TaskLinkType;
use App\Exceptions\TaskLinkException;
use App\Http\Requests\StoreTaskLinkRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskLink;
use App\Repositories\Contracts\TaskRepository;
use App\Services\TaskLinkService;
use Illuminate\Http\RedirectResponse;

class TaskLinkController extends Controller
{
    public function __construct(
        private TaskLinkService $links,
        private TaskRepository $tasks,
    ) {}

    /**
     * Create a link from this task (source) to another task in the project.
     */
    public function store(StoreTaskLinkRequest $request, Project $project, Task $task): RedirectResponse
    {
        $target = $this->tasks->find($request->validated('target_task_id'));

        if ($target === null || $target->project_id !== $project->id) {
            $this->toast('A kiválasztott feladat nem található ebben a projektben.', 'warning');

            return back();
        }

        $task->setRelation('project', $project);
        $target->setRelation('project', $project);

        try {
            $this->links->link($task, $target, TaskLinkType::from($request->validated('type')));
        } catch (TaskLinkException $e) {
            $this->toast($e->getMessage(), 'warning');

            return back();
        }

        $this->toast('Kapcsolat létrehozva.');

        return back();
    }

    /**
     * Remove a link that touches this task.
     */
    public function destroy(Project $project, Task $task, TaskLink $link): RedirectResponse
    {
        // This route doesn't scope its bindings, so confirm the task is the
        // project's and the link touches the task (as either end); otherwise the
        // URL is addressing something it has no business removing.
        abort_unless($task->project_id === $project->id, 404);
        abort_unless($link->source_task_id === $task->id || $link->target_task_id === $task->id, 404);

        $this->links->unlink($link);

        $this->toast('Kapcsolat törölve.');

        return back();
    }
}
