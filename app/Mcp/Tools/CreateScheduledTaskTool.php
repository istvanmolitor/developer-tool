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

#[Name('create-scheduled-task')]
#[Title('Ütemezett feladat létrehozása')]
#[Description('Új ütemezett feladat létrehozása: egy projekt, egy agent, egy prompt és egy cron kifejezés. Az ütemezés szerint a prompt szövege bekerül a prompt futások közé, és az agent lefuttatja a projekten. A cron öt mezős (perc óra hónap-napja hónap hét-napja), pl. "0 6 * * *" = naponta 06:00. A feladat a következő esedékes alkalomtól indul.')]
class CreateScheduledTaskTool extends LoggedTool
{
    use FormatsScheduledTasks;

    public function run(Request $request, ScheduledTaskRepository $scheduledTasks): Response
    {
        $validated = $request->validate([
            'project' => ['required', 'string'],
            'agent' => ['required', 'string'],
            'name' => ['required', 'string', 'max:255', Rule::unique('scheduled_tasks', 'name')],
            'prompt' => ['required', 'string', 'max:20000'],
            'cron_expression' => [
                'required', 'string', 'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! CronExpression::isValidExpression((string) $value)) {
                        $fail('Érvénytelen cron kifejezés.');
                    }
                },
            ],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $project = $this->resolveProject($validated['project']);

        if ($project === null) {
            return Response::error("Nincs „{$validated['project']}” nevű projekt. Használd a list-projects eszközt a nevekhez.");
        }

        $agent = $this->resolveAgent($validated['agent']);

        if ($agent === null) {
            return Response::error("Nincs „{$validated['agent']}” nevű agent. Használd a list-agents eszközt a nevekhez.");
        }

        $task = $scheduledTasks->create([
            'project_id' => $project->id,
            'agent_id' => $agent->id,
            'name' => $validated['name'],
            'prompt' => $validated['prompt'],
            'cron_expression' => $validated['cron_expression'],
            'is_active' => $validated['is_active'] ?? true,
            // Start from the next occurrence instead of catching up a past one.
            'last_run_at' => now(),
        ]);

        $task->load(['agent:id,name', 'project:id,name']);

        return Response::json([
            'message' => 'Ütemezett feladat létrehozva.',
            'scheduled_task' => $this->scheduledTaskToArray($task),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()
                ->description('A projekt neve (vagy azonosítója), amelyen a prompt fut.')
                ->required(),
            'agent' => $schema->string()
                ->description('Az agent neve (vagy azonosítója), amelyik a promptot futtatja. A nevekhez használd a list-agents eszközt.')
                ->required(),
            'name' => $schema->string()
                ->description('Az ütemezett feladat egyedi neve.')
                ->required(),
            'prompt' => $schema->string()
                ->description('A prompt szövege, ami minden ütemezett indításkor a prompt futások közé kerül.')
                ->required(),
            'cron_expression' => $schema->string()
                ->description('Öt mezős cron kifejezés (perc óra hónap-napja hónap hét-napja), pl. "0 6 * * *" = naponta 06:00, "*/15 * * * *" = negyedóránként.')
                ->required(),
            'is_active' => $schema->boolean()
                ->description('Aktív-e az ütemezés. Alapértelmezett: true.'),
        ];
    }
}
