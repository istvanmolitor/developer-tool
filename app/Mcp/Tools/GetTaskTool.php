<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\FormatsAttachments;
use App\Mcp\Servers\TaskServer;
use App\Models\Attachment;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskLink;
use App\Repositories\Contracts\TaskRepository;
use App\Services\TaskChangeFormatter;
use App\Services\TaskLinkService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-task')]
#[Title('Feladat beolvasása')]
#[Description('Egy feladat TELJES kontextusának beolvasása az azonosítója alapján: a feladat adatai, a projekt, a felelős agent (és hogy rád van-e osztva), a teljes hozzászólás-előzmény (ki mit csinált a feladattal), a változásnapló és a csatolt fájlok (abszolút útvonallal). Ezt akkor hívd, ha az EGÉSZ képre kíváncsi vagy (pl. a teljes előzményre, vagy ha egy promptban rákérdeznek a feladatra). Ha egy feladaton DOLGOZOL, előbb a `get-task-focus`-t hívd (a rád szabott, nem növekvő nézet); a teljes előzményért gyere ide.')]
#[IsReadOnly]
class GetTaskTool extends LoggedTool
{
    use FormatsAttachments;

    public function run(Request $request, TaskChangeFormatter $changes, TaskRepository $tasks, TaskLinkService $links): Response
    {
        $validated = $request->validate([
            'task_id' => ['required', 'integer'],
        ]);

        $task = $tasks->findWithDetails($validated['task_id']);

        if ($task === null) {
            return Response::error("Nincs {$validated['task_id']} azonosítójú feladat.");
        }

        // The agent of the current run, so the agent can tell at a glance whether
        // the task is assigned to it ("mi vonatkozik rám") or it is reading
        // someone else's task for context.
        $currentAgentId = TaskServer::currentAgentId();

        // Links from this task's perspective (outward and inward), plus the
        // dependency gate: which still-unfinished tasks hold back its run.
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
            'comments' => $task->comments
                ->map(fn (TaskComment $comment): array => $comment->toDisplayArray())
                ->all(),
            'changes' => $changes->format($task->taskChanges),
            'attachments' => $task->attachments
                ->map(fn (Attachment $attachment): array => $this->attachmentToArray($attachment))
                ->all(),
            'links' => $linkRows,
            // A futás függőségi kapuja: ha blocked=true, a feladat automatikus
            // indítása VÁR, amíg a blockers listában szereplő, még befejezetlen
            // feladatok el nem készülnek (done/closed).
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
                ->description('A beolvasandó feladat azonosítója.')
                ->required(),
        ];
    }
}
