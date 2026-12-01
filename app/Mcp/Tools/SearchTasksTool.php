<?php

namespace App\Mcp\Tools;

use App\Enums\SearchType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Mcp\Concerns\SearchesIndex;
use App\Services\Search\SearchCriteria;
use App\Services\Search\SearchHit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search-tasks')]
#[Title('Keresés a feladatokban')]
#[Description('Szabadszavas keresés a feladatok címében és leírásában. Akkor használd, ha nem tudod, melyik feladatról van szó — a list-tasks csak szűr, nem keres. A találat azonosítójával a get-task eszköz adja a teljes kontextust.')]
#[IsReadOnly]
class SearchTasksTool extends Tool
{
    use SearchesIndex;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            ...$this->searchRules(),
            'project' => ['nullable', 'string'],
            'status' => ['nullable', 'in:draft,todo,in_progress,done,closed'],
            'priority' => ['nullable', 'in:low,medium,high'],
            'type' => ['nullable', 'in:development,design,bug,documentation,testing,other'],
            'agent' => ['nullable', 'string'],
        ]);

        $scope = $this->resolveSearchScope($validated['project'] ?? null);

        if (is_string($scope)) {
            return Response::error($scope);
        }

        $agentId = null;

        if (! empty($validated['agent'])) {
            $agent = $this->resolveAgent($validated['agent']);

            if ($agent === null) {
                return Response::error("Nincs „{$validated['agent']}” nevű agent. Használd a list-agents eszközt a nevekhez.");
            }

            $agentId = $agent->id;
        }

        $criteria = $this->searchCriteria(SearchCriteria::for(SearchType::Task), $validated)
            ->where('project_id', $scope)
            ->where('status', $validated['status'] ?? null)
            ->where('priority', $validated['priority'] ?? null)
            ->where('task_type', $validated['type'] ?? null)
            ->where('agent_ids', $agentId);

        return $this->searchResponse($criteria, fn (SearchHit $hit, array $document): array => [
            'title' => $document['title'] ?? null,
            'status' => $document['status'] ?? null,
            'priority' => $document['priority'] ?? null,
            'type' => $document['task_type'] ?? null,
            'due_date' => $document['due_date'] ?? null,
            'updated_at' => $document['updated_at'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->searchSchema($schema, 'A keresett kifejezés; a feladatok címében és leírásában keres.'),
            'project' => $schema->string()
                ->description('Opcionális projekt-szűrő (név vagy azonosító). Agent-futásban alapértelmezetten a futás projektje.'),
            'status' => $schema->string()
                ->description('Opcionális státusz-szűrő.')
                ->enum(array_map(fn (TaskStatus $status): string => $status->value, TaskStatus::cases())),
            'priority' => $schema->string()
                ->description('Opcionális prioritás-szűrő.')
                ->enum(array_map(fn (TaskPriority $priority): string => $priority->value, TaskPriority::cases())),
            'type' => $schema->string()
                ->description('Opcionális típus-szűrő.')
                ->enum(array_map(fn (TaskType $type): string => $type->value, TaskType::cases())),
            'agent' => $schema->string()
                ->description('Opcionális: csak az ehhez az agenthez rendelt feladatok (név, slug vagy azonosító).'),
        ];
    }
}
