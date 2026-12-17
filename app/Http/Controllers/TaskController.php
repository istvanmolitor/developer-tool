<?php

namespace App\Http\Controllers;

use App\Enums\SearchType;
use App\Enums\TaskLinkType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Exceptions\TaskHandoffException;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\AgentMessage;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\Questionnaire;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskLink;
use App\Repositories\Contracts\AgentRepository;
use App\Repositories\Contracts\SprintRepository;
use App\Repositories\Contracts\TaskRepository;
use App\Services\Search\SearchCriteria;
use App\Services\Search\SearchService;
use App\Services\TaskChangeFormatter;
use App\Services\TaskLinkService;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function __construct(
        private TaskService $tasks,
        private AgentRepository $agents,
        private SprintRepository $sprints,
    ) {}

    /**
     * The project's tasks from the search index: filterable by free text,
     * status, priority, type and assignee, and paginated.
     */
    public function index(Request $request, Project $project, SearchService $search): Response
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'status' => TaskStatus::tryFrom($request->string('status')->toString())?->value,
            'priority' => TaskPriority::tryFrom($request->string('priority')->toString())?->value,
            'type' => TaskType::tryFrom($request->string('type')->toString())?->value,
            'agent' => $request->integer('agent') ?: null,
        ];

        $results = $search->search(
            SearchCriteria::for(SearchType::Task)
                ->matching($filters['q'])
                ->where('project_id', $project->id)
                ->where('status', $filters['status'])
                ->where('priority', $filters['priority'])
                ->where('task_type', $filters['type'])
                ->where('agent_ids', $filters['agent'])
                ->orderBy('position')
                ->paginate($request->integer('page', 1), 20),
        );

        return Inertia::render('Projects/Tasks/Index', [
            'project' => $project,
            // Hydration builder for the search-result paginator.
            'tasks' => $results->paginate(Task::query()->with(['agent:id,name', 'sprint:id,name']), $request),
            'filters' => $filters,
            'search_degraded' => $results->degraded,
            'statuses' => $this->statusOptions(),
            'priorities' => $this->priorityOptions(),
            'types' => $this->typeOptions(),
            'agents' => $this->agentOptions(),
        ]);
    }

    /**
     * JSON task search within the project for the task-picker modal: a free-text
     * title match, capped and optionally excluding one task (e.g. the current
     * one, so a task can't be linked to itself). Scales past a plain dropdown.
     */
    public function picker(Request $request, Project $project, TaskRepository $taskRepository): JsonResponse
    {
        $tasks = $taskRepository->searchWithinProject(
            $project,
            trim($request->string('q')->toString()),
            $request->integer('exclude') ?: null,
            20,
        );

        return response()->json([
            'tasks' => $tasks->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status->value,
                'status_label' => $task->status->label(),
            ])->all(),
        ]);
    }

    public function create(Project $project): Response
    {
        return Inertia::render('Projects/Tasks/Create', [
            'project' => $project,
            'statuses' => $this->statusOptions(),
            'priorities' => $this->priorityOptions(),
            'types' => $this->typeOptions(),
            'agents' => $this->agentOptions(),
            'sprints' => $this->sprintOptions($project),
        ]);
    }

    public function store(StoreTaskRequest $request, Project $project): RedirectResponse
    {
        $this->tasks->create($project, $request->validated());

        $this->toast('Feladat létrehozva.');

        return redirect()->route('projects.tasks.index', $project);
    }

    public function show(Project $project, Task $task, TaskChangeFormatter $formatter, TaskLinkService $links): Response
    {
        $task->load([
            'outgoingLinks.target:id,title,status',
            'incomingLinks.source:id,title,status',
        ]);

        $blockers = $links->unfinishedBlockersOf($task);

        return Inertia::render('Projects/Tasks/Show', [
            'project' => $project,
            'task' => $task
                ->load(
                    'agent:id,name,avatar_path,updated_at',
                    'sprint:id,name,status',
                    'createdByUser:id,name,avatar_path,updated_at',
                    'createdByAgent:id,name,avatar_path,updated_at',
                )
                ->append('creator'),
            'types' => $this->typeOptions(),
            'history' => $formatter->format(
                $task->taskChanges()->with([
                    'user:id,name,avatar_path,updated_at',
                    'agent:id,name,avatar_path,updated_at',
                ])->get()
            ),
            'comments' => $task->comments()
                ->with(['user:id,name', 'agent:id,name'])
                ->get()
                ->map(fn (TaskComment $comment): array => $comment->toDisplayArray()),
            'messages' => $task->messages()
                ->with(['sender:id,name', 'recipient:id,name'])
                ->get()
                ->map(fn (AgentMessage $message): array => $message->toDisplayArray()),
            'attachments' => $task->attachments()
                ->orderBy('attachments.id')
                ->get()
                ->map(fn (Attachment $attachment): array => [
                    'id' => $attachment->id,
                    'filename' => $attachment->filename,
                    'mime_type' => $attachment->mime_type,
                    'size' => $attachment->size,
                    'source' => $attachment->source,
                    'created_at' => $attachment->created_at?->toIso8601String(),
                ]),
            'links' => [
                'outgoing' => $task->outgoingLinks
                    ->map(fn (TaskLink $link): array => $this->linkToArray($link, $link->type->outwardLabel(), $link->target))
                    ->values(),
                'incoming' => $task->incomingLinks
                    ->map(fn (TaskLink $link): array => $this->linkToArray($link, $link->type->inwardLabel(), $link->source))
                    ->values(),
                'blocked' => $blockers->isNotEmpty(),
                'blocker_ids' => $blockers->pluck('id')->values(),
            ],
            'link_types' => array_map(
                fn (TaskLinkType $type): array => [
                    'value' => $type->value,
                    'label' => $type->outwardLabel(),
                ],
                TaskLinkType::cases(),
            ),
            'questionnaires' => $task->questionnaires()
                ->with('recipientMailAddress:id,mail')
                ->withCount('questions')
                ->orderByDesc('questionnaires.id')
                ->get()
                ->map(fn (Questionnaire $questionnaire): array => [
                    'id' => $questionnaire->id,
                    'title' => $questionnaire->title,
                    'status' => $questionnaire->status->value,
                    'status_label' => $questionnaire->status->label(),
                    'recipient_email' => $questionnaire->recipientEmail(),
                    'questions_count' => $questionnaire->questions_count,
                ]),
        ]);
    }

    /**
     * Shape one link for the task detail page from the current task's side: the
     * relation wording and the task on the other end (with a status label).
     *
     * @return array{link_id: int, type: string, relation: string, task: array{id: int, title: string, status: string, status_label: string}|null}
     */
    private function linkToArray(TaskLink $link, string $relation, ?Task $other): array
    {
        return [
            'link_id' => $link->id,
            'type' => $link->type->value,
            'relation' => $relation,
            'task' => $other === null ? null : [
                'id' => $other->id,
                'title' => $other->title,
                'status' => $other->status->value,
                'status_label' => $other->status->label(),
            ],
        ];
    }

    /**
     * Put the task into the execution queue: set it to todo and mark it for
     * automatic running, then let the serial processor pick it up when the
     * system is free and the task reaches the top. (No direct, queue-bypassing
     * run — everything goes through the processor.)
     */
    public function run(Project $project, Task $task): RedirectResponse
    {
        $task->setRelation('project', $project);

        $this->tasks->update($task, [
            'status' => TaskStatus::Todo,
            'auto_run' => true,
        ]);

        $task->loadMissing('agent');

        if ($task->agent === null) {
            $this->toast('A feladat a végrehajtási sorba került, de agent nélkül nem indul el — rendelj hozzá egyet.', 'warning');
        } else {
            $this->toast("A(z) „{$task->title}” feladat a végrehajtási sorba került.");
        }

        return back();
    }

    public function edit(Project $project, Task $task): Response
    {
        return Inertia::render('Projects/Tasks/Edit', [
            'project' => $project,
            'task' => $task,
            'statuses' => $this->statusOptions(),
            'priorities' => $this->priorityOptions(),
            'types' => $this->typeOptions(),
            'agents' => $this->agentOptions(),
            'sprints' => $this->sprintOptions($project),
        ]);
    }

    public function update(UpdateTaskRequest $request, Project $project, Task $task): RedirectResponse
    {
        try {
            $this->tasks->update($task, $request->validated());
        } catch (TaskHandoffException $exception) {
            // Setting an auto_run task to "done" needs a different approver agent.
            $this->toast($exception->getMessage(), 'warning');

            return back();
        }

        $this->toast('Feladat frissítve.');

        // An inline change from a list (PATCH) leaves the user on that list —
        // which may be the all-projects one; the edit form (PUT) is done with.
        return $request->isMethod('patch')
            ? back()
            : redirect()->route('projects.tasks.index', $project);
    }

    public function destroy(Project $project, Task $task): RedirectResponse
    {
        $this->tasks->delete($task);

        $this->toast('Feladat törölve.');

        // Deleting happens from a task list, which may be the all-projects one.
        return back();
    }

    /**
     * Status values with Hungarian labels for the frontend selects.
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

    /**
     * Priority values with Hungarian labels for the frontend selects.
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
     * Type values with Hungarian labels for the frontend selects and badges.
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

    /**
     * Assignable agents for the task form's assignee select.
     *
     * @return list<array{id: int, name: string, avatar_url: string|null}>
     */
    private function agentOptions(): array
    {
        $options = [];

        foreach ($this->agents->allOrderedByName(['id', 'name', 'avatar_path', 'updated_at']) as $agent) {
            $options[] = ['id' => $agent->id, 'name' => $agent->name, 'avatar_url' => $agent->avatar_url];
        }

        return $options;
    }

    /**
     * The project's sprints for the task form's (optional) sprint select.
     *
     * @return list<array{id: int, name: string}>
     */
    private function sprintOptions(Project $project): array
    {
        $options = [];

        foreach ($this->sprints->forProject($project) as $sprint) {
            $options[] = ['id' => $sprint->id, 'name' => $sprint->name];
        }

        return $options;
    }
}
