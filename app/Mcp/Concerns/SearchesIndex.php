<?php

namespace App\Mcp\Concerns;

use App\Mcp\Servers\TaskServer;
use App\Repositories\Contracts\ProjectRepository;
use App\Services\Search\SearchCriteria;
use App\Services\Search\SearchHit;
use App\Services\Search\SearchResults;
use App\Services\Search\SearchService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;

/**
 * The shared half of the per-domain search tools: the arguments every search
 * takes, and turning the hits into the compact rows an agent reads.
 *
 * Each tool decides what it searches (its own search type and filters); this
 * trait only runs the criteria and shapes the answer.
 */
trait SearchesIndex
{
    use FormatsTasks;

    /**
     * The most hits one call returns.
     */
    private const MAX_LIMIT = 50;

    /**
     * How many hits a call returns when it does not say.
     */
    private const DEFAULT_LIMIT = 10;

    /**
     * Validation rules for the arguments every search tool takes.
     *
     * @return array<string, list<mixed>>
     */
    protected function searchRules(): array
    {
        return [
            'query' => ['required', 'string', 'min:2', 'max:500'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Schema for the arguments every search tool takes.
     *
     * @return array<string, mixed>
     */
    protected function searchSchema(JsonSchema $schema, string $queryDescription): array
    {
        return [
            'query' => $schema->string()
                ->description($queryDescription)
                ->required(),
            'limit' => $schema->integer()
                ->description('Hány találat jöjjön vissza (alapértelmezett: '.self::DEFAULT_LIMIT.', legfeljebb '.self::MAX_LIMIT.').'),
            'page' => $schema->integer()
                ->description('Hányadik találati oldal (alapértelmezett: 1).'),
        ];
    }

    /**
     * Start the criteria from the validated arguments: the free text and the page.
     *
     * @param  array<string, mixed>  $validated
     */
    protected function searchCriteria(SearchCriteria $criteria, array $validated): SearchCriteria
    {
        return $criteria
            ->matching((string) $validated['query'])
            ->paginate(
                (int) ($validated['page'] ?? 1),
                (int) ($validated['limit'] ?? self::DEFAULT_LIMIT),
            );
    }

    /**
     * Run the search and shape the answer. The callback adds the type-specific
     * fields of a row from the hit's document.
     *
     * @param  callable(SearchHit, array<string, mixed>): array<string, mixed>  $row
     */
    protected function searchResponse(SearchCriteria $criteria, callable $row): Response
    {
        $results = app(SearchService::class)->search($criteria);

        $projectNames = app(ProjectRepository::class)->namesByIds(array_values(array_filter(
            array_map(fn (SearchHit $hit): mixed => $hit->document['project_id'] ?? null, $results->hits),
        )));

        $rows = array_map(function (SearchHit $hit) use ($row, $projectNames): array {
            $document = $hit->document;

            return [
                'model' => $hit->model,
                'id' => $hit->modelId,
                'project' => $projectNames[$document['project_id'] ?? null] ?? null,
                ...$row($hit, $document),
                'snippet' => $this->plainText($hit->snippet),
            ];
        }, $results->hits);

        return Response::json([
            'query' => $criteria->query,
            'count' => count($rows),
            'total' => $results->total,
            'page' => $results->page,
            'per_page' => $results->perPage,
            ...$this->degradedNote($results),
            'results' => $rows,
        ]);
    }

    /**
     * The project ids a search is kept to: the named project, or — in an agent
     * run that did not name one — the run's own project, so an agent does not
     * read into other projects by accident. Outside a run (and for the servers
     * that are not bound to one) nothing is excluded.
     *
     * @return list<int>|string The project ids (empty: every project), or an error message.
     */
    protected function resolveSearchScope(?string $project): array|string
    {
        if ($project !== null && $project !== '') {
            $resolved = $this->resolveProject($project);

            if ($resolved === null) {
                return "Nincs „{$project}” nevű projekt. Használd a list-projects eszközt a nevekhez.";
            }

            return [$resolved->id];
        }

        // Every run-bound server carries the run's id in the same variable, so
        // this reads the current run's project whichever server is asking.
        $current = TaskServer::currentProjectId();

        return $current === null ? [] : [$current];
    }

    /**
     * Say it out loud when Elasticsearch was unreachable and the database
     * answered instead, so the agent does not read a partial list as the whole.
     *
     * @return array<string, mixed>
     */
    private function degradedNote(SearchResults $results): array
    {
        if (! $results->degraded) {
            return [];
        }

        return [
            'degraded' => true,
            'note' => 'Az Elasticsearch nem elérhető, a találatok az adatbázisból jöttek: a sorrend és a teljesség nem garantált.',
        ];
    }

    /**
     * The highlighted snippet as plain text — the markup only helps a browser.
     */
    private function plainText(?string $snippet): ?string
    {
        if ($snippet === null) {
            return null;
        }

        return html_entity_decode(strip_tags($snippet), ENT_QUOTES | ENT_HTML5);
    }
}
