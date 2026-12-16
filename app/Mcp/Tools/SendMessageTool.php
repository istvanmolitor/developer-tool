<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesMessagingContext;
use App\Repositories\Contracts\AgentMessageRepository;
use App\Repositories\Contracts\TaskRepository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('send-message')]
#[Title('Üzenet küldése agentnek')]
#[Description('Üzenet küldése egy másik agentnek ugyanazon a projekten belül. A címzett a list-messages eszközzel olvassa el.')]
class SendMessageTool extends LoggedTool
{
    use ResolvesMessagingContext;

    public function __construct(private AgentMessageRepository $messages) {}

    public function run(Request $request): Response
    {
        $validated = $request->validate([
            'to' => ['required', 'string'],
            'body' => ['required', 'string', 'max:20000'],
            'task_id' => ['nullable', 'integer'],
            'project' => ['nullable', 'string'],
            'agent' => ['nullable', 'string'],
        ]);

        $context = $this->resolveMessagingContext($validated);

        if (is_string($context)) {
            return Response::error($context);
        }

        [$sender, $project] = $context;

        $recipient = $this->resolveAgent($validated['to']);

        if ($recipient === null) {
            return Response::error("Nincs „{$validated['to']}” nevű agent. Használd a list-agents eszközt a nevekhez.");
        }

        if ($recipient->is($sender)) {
            return Response::error('Saját magadnak nem küldhetsz üzenetet.');
        }

        // A task-bound message hands off a specific task; the task must belong to
        // the messaging project, so the hand-off is delivered on the right task.
        $taskId = $validated['task_id'] ?? null;

        if ($taskId !== null) {
            $task = app(TaskRepository::class)->find($taskId);

            if ($task === null || $task->project_id !== $project->id) {
                return Response::error("Nincs {$taskId} azonosítójú feladat ebben a projektben.");
            }
        }

        $message = $this->messages->create([
            'project_id' => $project->id,
            'task_id' => $taskId,
            'sender_agent_id' => $sender->id,
            'recipient_agent_id' => $recipient->id,
            'body' => $validated['body'],
        ]);

        return Response::json([
            'message' => "Üzenet elküldve neki: {$recipient->name}.",
            'project' => $project->name,
            'sent' => $message->setRelation('sender', $sender)->setRelation('recipient', $recipient)->toDisplayArray(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'to' => $schema->string()
                ->description('A címzett agent neve, slug-ja vagy azonosítója.')
                ->required(),
            'body' => $schema->string()
                ->description('Az üzenet szövege.')
                ->required(),
            'task_id' => $schema->integer()
                ->description('Opcionális: ha ez az üzenet egy feladat átadása, a feladat azonosítója. A címzett a get-task-focus eszközben kapja meg a feladaton dolgozva. Üresen hagyva feladathoz nem kötött üzenet.'),
            ...$this->messagingContextSchema($schema),
        ];
    }
}
