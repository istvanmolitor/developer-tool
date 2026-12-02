<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\FormatsScheduledTasks;
use App\Repositories\Contracts\ScheduledTaskRepository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-scheduled-task')]
#[Title('Ütemezett feladat beolvasása')]
#[Description('Egy ütemezett feladat teljes adatainak beolvasása az azonosítója alapján: projekt, agent, prompt, cron kifejezés, aktív állapot és az utolsó futás ideje.')]
#[IsReadOnly]
class GetScheduledTaskTool extends LoggedTool
{
    use FormatsScheduledTasks;

    public function run(Request $request, ScheduledTaskRepository $scheduledTasks): Response
    {
        $validated = $request->validate([
            'scheduled_task_id' => ['required', 'integer'],
        ]);

        $task = $scheduledTasks->find($validated['scheduled_task_id']);

        if ($task === null) {
            return Response::error("Nincs {$validated['scheduled_task_id']} azonosítójú ütemezett feladat.");
        }

        $task->load(['agent:id,name', 'project:id,name']);

        return Response::json([
            'scheduled_task' => $this->scheduledTaskToArray($task),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'scheduled_task_id' => $schema->integer()
                ->description('A beolvasandó ütemezett feladat azonosítója.')
                ->required(),
        ];
    }
}
