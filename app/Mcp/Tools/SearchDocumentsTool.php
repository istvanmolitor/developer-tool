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

#[Name('search-documents')]
#[Title('Keresés a dokumentumokban')]
#[Description('Szabadszavas keresés a projektek betöltött dokumentumaiban (specifikációk, tervek, elemzések, dokumentációk): a tartalomban, a címben és az útvonalban. Itt nézz utána, mi született már egy témában, mielőtt újat írnál. A találat path mezője a fájl útvonala a projekt docs mappájában — azt már a fájlrendszerből is elolvashatod.')]
#[IsReadOnly]
class SearchDocumentsTool extends Tool
{
    use SearchesIndex;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            ...$this->searchRules(),
            'project' => ['nullable', 'string'],
        ]);

        $scope = $this->resolveSearchScope($validated['project'] ?? null);

        if (is_string($scope)) {
            return Response::error($scope);
        }

        $criteria = $this->searchCriteria(SearchCriteria::for(SearchType::Document), $validated)
            ->where('project_id', $scope);

        return $this->searchResponse($criteria, fn (SearchHit $hit, array $document): array => [
            'title' => $document['title'] ?? null,
            'path' => $document['path'] ?? null,
            'updated_at' => $document['updated_at'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->searchSchema($schema, 'A keresett kifejezés; a dokumentumok tartalmában, címében és útvonalában keres.'),
            'project' => $schema->string()
                ->description('Opcionális projekt-szűrő (név vagy azonosító). Agent-futásban alapértelmezetten a futás projektje.'),
        ];
    }
}
