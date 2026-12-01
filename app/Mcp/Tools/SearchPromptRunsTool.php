<?php

namespace App\Mcp\Tools;

use App\Enums\PromptRunStatus;
use App\Enums\SearchType;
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

#[Name('search-prompt-runs')]
#[Title('Keresés a korábbi futtatásokban')]
#[Description('Szabadszavas keresés a korábbi agent-futtatások promptjában és kimenetében. Így derül ki, kapott-e már valaki hasonló feladatot és mi lett az eredménye, mielőtt újra kiosztanád. A találat id mezőjével a get-prompt-run adja a teljes kimenetet.')]
#[IsReadOnly]
class SearchPromptRunsTool extends Tool
{
    use SearchesIndex;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            ...$this->searchRules(),
            'project' => ['nullable', 'string'],
            'agent' => ['nullable', 'string'],
            'status' => ['nullable', 'in:pending,running,completed,failed'],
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

        $criteria = $this->searchCriteria(SearchCriteria::for(SearchType::Prompt), $validated)
            ->where('project_id', $scope)
            ->where('agent_ids', $agentId)
            ->where('status', $validated['status'] ?? null);

        return $this->searchResponse($criteria, fn (SearchHit $hit, array $document): array => [
            'prompt' => $document['title'] ?? null,
            'status' => $document['status'] ?? null,
            'created_at' => $document['created_at'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->searchSchema($schema, 'A keresett kifejezés; a futtatások promptjában és kimenetében keres.'),
            'project' => $schema->string()
                ->description('Opcionális projekt-szűrő (név vagy azonosító). Agent-futásban alapértelmezetten a futás projektje.'),
            'agent' => $schema->string()
                ->description('Opcionális: csak ennek az agentnek a futtatásai (név, slug vagy azonosító).'),
            'status' => $schema->string()
                ->description('Opcionális státusz-szűrő.')
                ->enum(array_map(fn (PromptRunStatus $status): string => $status->value, PromptRunStatus::cases())),
        ];
    }
}
