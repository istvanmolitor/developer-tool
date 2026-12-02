<?php

namespace App\Mcp\Tools;

use App\Repositories\Contracts\ScheduledTaskRepository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('delete-scheduled-task')]
#[Title('Ütemezett feladat törlése')]
#[Description('Egy ütemezett feladat végleges törlése az azonosítója alapján. A feladat többé nem fut le.')]
class DeleteScheduledTaskTool extends LoggedTool
{
    public function run(Request $request, ScheduledTaskRepository $scheduledTasks): Response
    {
        $validated = $request->validate([
            'scheduled_task_id' => ['required', 'integer'],
        ]);

        $task = $scheduledTasks->find($validated['scheduled_task_id']);

        if ($task === null) {
            return Response::error("Nincs {$validated['scheduled_task_id']} azonosítójú ütemezett feladat.");
        }

        $scheduledTasks->delete($task);

        return Response::json([
            'message' => "A(z) {$validated['scheduled_task_id']} azonosítójú ütemezett feladat törölve.",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'scheduled_task_id' => $schema->integer()
                ->description('A törlendő ütemezett feladat azonosítója.')
                ->required(),
        ];
    }
}
