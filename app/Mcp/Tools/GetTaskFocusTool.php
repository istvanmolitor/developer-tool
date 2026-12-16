<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\FormatsAttachments;
use App\Mcp\Concerns\FormatsTasks;
use App\Mcp\Servers\TaskServer;
use App\Models\AgentMessage;
use App\Models\Attachment;
use App\Models\Task;
use App\Models\TaskLink;
use App\Repositories\Contracts\AgentMessageRepository;
use App\Repositories\Contracts\PromptRunRepository;
use App\Repositories\Contracts\TaskRepository;
use App\Services\TaskLinkService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-task-focus')]
#[Title('Feladat — rád szabott nézet')]
#[Description('Egy feladat RÁD SZABOTT, lényegre törő nézete: a feladat definíciója (cím, leírás, típus, prioritás, státusz, határidő), hogy rád van-e osztva, a NEKED szóló átadó üzenetek (mit csinálj most), a blokkolók és a mutatók (csatolmányok, kapcsolatok). Ezt hívd elsőként, amikor egy feladaton dolgozol — csak azt adja vissza, amivel dolgoznod kell, és nem nő az átadásokkal. A teljes hozzászólás-előzményt és változásnaplót NEM adja; ahhoz a get-task vagy a list-task-comments kell.')]
#[IsReadOnly]
class GetTaskFocusTool extends LoggedTool
{
    use FormatsAttachments;
    use FormatsTasks;

    public function run(Request $request, TaskRepository $tasks, TaskLinkService $links, AgentMessageRepository $messages, PromptRunRepository $promptRuns): Response
    {
        $validated = $request->validate([
            'task_id' => ['required', 'integer'],
        ]);

        $task = $tasks->findForFocus($validated['task_id']);

        if ($task === null) {
            return Response::error("Nincs {$validated['task_id']} azonosítójú feladat.");
        }

        $currentAgentId = TaskServer::currentAgentId();

        // The hand-off messages addressed to the current agent on this task since
        // its last finished run on the task — its current work. Read without
        // marking read, so a restarted run still sees them (see the plan, 4.2).
        $directed = [];

        if ($currentAgentId !== null) {
            $since = $promptRuns->lastFinishedAtForAgentOnTask($task->id, $currentAgentId);

            $directed = $messages
                ->forTaskSince($task->id, $currentAgentId, $since)
                ->map(fn (AgentMessage $message): array => $message->toDisplayArray())
                ->all();
        }

        $linkRows = $task->outgoingLinks
            ->merge($task->incomingLinks)
            ->map(fn (TaskLink $link): array => $this->taskLinkToArray($link, $task))
            ->values()
            ->all();

        $blockers = $links->unfinishedBlockersOf($task);

        return Response::json([
            'task' => $this->taskToArray($task) + [
                'type_label' => $task->type->label(),
                'status_label' => $task->status->label(),
                'priority_label' => $task->priority->label(),
            ],
            'project' => [
                'name' => $task->project->name ?? null,
                'path' => $task->project->path ?? null,
            ],
            'assigned_agent' => $task->agent?->name,
            'assigned_to_you' => $currentAgentId !== null && $task->agent_id === $currentAgentId,
            // A neked szóló átadó üzenetek: ezzel kezdd, ez a „mit csinálj most".
            'messages' => $directed,
            'attachments' => $task->attachments
                ->map(fn (Attachment $attachment): array => $this->attachmentToArray($attachment))
                ->all(),
            'links' => $linkRows,
            'blocked' => $blockers->isNotEmpty(),
            'blockers' => $blockers
                ->map(fn (Task $blocker): array => [
                    'id' => $blocker->id,
                    'title' => $blocker->title,
                    'status' => $blocker->status->value,
                ])
                ->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task_id' => $schema->integer()
                ->description('A feladat azonosítója, amin dolgozol.')
                ->required(),
        ];
    }
}
