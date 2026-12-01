<?php

namespace App\Mcp\Tools;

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

#[Name('search-comments')]
#[Title('Keresés a feladat-hozzászólásokban')]
#[Description('Szabadszavas keresés a feladatok hozzászólásaiban — ebben áll a munka előzménye: korábbi döntések, eredmények, kérdések. A list-task-comments ezzel szemben csak egy ismert feladat kommentjeit sorolja fel. A találat task_id mezőjével a get-task adja a teljes feladatot.')]
#[IsReadOnly]
class SearchCommentsTool extends Tool
{
    use SearchesIndex;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            ...$this->searchRules(),
            'project' => ['nullable', 'string'],
            'task_id' => ['nullable', 'integer'],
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

        $criteria = $this->searchCriteria(SearchCriteria::for(SearchType::Comment), $validated)
            ->where('project_id', $scope)
            ->where('task_id', $validated['task_id'] ?? null)
            ->where('agent_ids', $agentId);

        return $this->searchResponse($criteria, fn (SearchHit $hit, array $document): array => [
            'task_id' => $document['task_id'] ?? null,
            'task_title' => $document['title'] ?? null,
            'author' => $document['extra'] ?? null,
            'created_at' => $document['created_at'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->searchSchema($schema, 'A keresett kifejezés; a hozzászólások szövegében és a feladat címében keres.'),
            'project' => $schema->string()
                ->description('Opcionális projekt-szűrő (név vagy azonosító). Agent-futásban alapértelmezetten a futás projektje.'),
            'task_id' => $schema->integer()
                ->description('Opcionális: csak ennek a feladatnak a hozzászólásai.'),
            'agent' => $schema->string()
                ->description('Opcionális: csak az ettől az agenttől származó hozzászólások (név, slug vagy azonosító).'),
        ];
    }
}
