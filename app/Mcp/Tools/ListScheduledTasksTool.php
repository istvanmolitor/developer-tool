<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\FormatsScheduledTasks;
use App\Models\ScheduledTask;
use App\Repositories\Contracts\ScheduledTaskRepository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-scheduled-tasks')]
#[Title('Ütemezett feladatok listázása')]
#[Description('Az ütemezett feladatok listázása névsorban. Opcionálisan szűrhető egy projektre (név vagy azonosító) és csak az aktívakra. Minden sor tartalmazza a projektet, agentet, promptot, a cron kifejezést, az aktív állapotot és az utolsó futás idejét.')]
#[IsReadOnly]
class ListScheduledTasksTool extends LoggedTool
{
    use FormatsScheduledTasks;

    public function run(Request $request, ScheduledTaskRepository $scheduledTasks): Response
    {
        $validated = $request->validate([
            'project' => ['nullable', 'string'],
            'only_active' => ['nullable', 'boolean'],
        ]);

        $projectId = null;

        if (! empty($validated['project'])) {
            $project = $this->resolveProject($validated['project']);

            if ($project === null) {
                return Response::error("Nincs „{$validated['project']}” nevű projekt. Használd a list-projects eszközt a nevekhez.");
            }

            $projectId = $project->id;
        }

        $tasks = $scheduledTasks->allForIndex()
            ->when($projectId !== null, fn ($items) => $items->where('project_id', $projectId))
            ->when(! empty($validated['only_active']), fn ($items) => $items->where('is_active', true))
            ->map(fn (ScheduledTask $task): array => $this->scheduledTaskToArray($task))
            ->values()
            ->all();

        return Response::json([
            'count' => count($tasks),
            'scheduled_tasks' => $tasks,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()
                ->description('Opcionális: csak ennek a projektnek (név vagy azonosító) az ütemezett feladatai.'),
            'only_active' => $schema->boolean()
                ->description('Ha igaz, csak az aktív ütemezett feladatok jönnek vissza.'),
        ];
    }
}
