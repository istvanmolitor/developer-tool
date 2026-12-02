<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\FormatsScheduledTasks;
use App\Repositories\Contracts\ScheduledTaskRepository;
use Closure;
use Cron\CronExpression;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('update-scheduled-task')]
#[Title('Ütemezett feladat módosítása')]
#[Description('Egy meglévő ütemezett feladat módosítása az azonosítója alapján. Csak a megadott mezők változnak. A projekt és az agent névvel (vagy azonosítóval) adható meg; aktiváláshoz/kikapcsoláshoz az is_active mezőt állítsd.')]
class UpdateScheduledTaskTool extends LoggedTool
{
    use FormatsScheduledTasks;

    public function run(Request $request, ScheduledTaskRepository $scheduledTasks): Response
    {
        $validated = $request->validate([
            'scheduled_task_id' => ['required', 'integer'],
            'project' => ['sometimes', 'required', 'string'],
            'agent' => ['sometimes', 'required', 'string'],
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('scheduled_tasks', 'name')->ignore($request->integer('scheduled_task_id'))],
            'prompt' => ['sometimes', 'required', 'string', 'max:20000'],
            'cron_expression' => [
                'sometimes', 'required', 'string', 'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! CronExpression::isValidExpression((string) $value)) {
                        $fail('Érvénytelen cron kifejezés.');
                    }
                },
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $task = $scheduledTasks->find($validated['scheduled_task_id']);

        if ($task === null) {
            return Response::error("Nincs {$validated['scheduled_task_id']} azonosítójú ütemezett feladat.");
        }

        $attributes = collect($validated)->except(['scheduled_task_id', 'project', 'agent'])->all();

        if ($request->has('project')) {
            $project = $this->resolveProject((string) $validated['project']);

            if ($project === null) {
                return Response::error("Nincs „{$validated['project']}” nevű projekt. Használd a list-projects eszközt a nevekhez.");
            }

            $attributes['project_id'] = $project->id;
        }

        if ($request->has('agent')) {
            $agent = $this->resolveAgent((string) $validated['agent']);

            if ($agent === null) {
                return Response::error("Nincs „{$validated['agent']}” nevű agent. Használd a list-agents eszközt a nevekhez.");
            }

            $attributes['agent_id'] = $agent->id;
        }

        $scheduledTasks->update($task, $attributes);

        $task->refresh()->load(['agent:id,name', 'project:id,name']);

        return Response::json([
            'message' => 'Ütemezett feladat frissítve.',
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
                ->description('A módosítandó ütemezett feladat azonosítója.')
                ->required(),
            'project' => $schema->string()
                ->description('Új projekt (név vagy azonosító).'),
            'agent' => $schema->string()
                ->description('Új agent (név vagy azonosító).'),
            'name' => $schema->string()
                ->description('Új egyedi név.'),
            'prompt' => $schema->string()
                ->description('Új prompt szöveg.'),
            'cron_expression' => $schema->string()
                ->description('Új cron kifejezés (öt mező), pl. "0 8 * * 1" = hetente hétfőn 08:00.'),
            'is_active' => $schema->boolean()
                ->description('Az ütemezés be-/kikapcsolása.'),
        ];
    }
}
