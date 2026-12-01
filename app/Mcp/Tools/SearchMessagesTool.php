<?php

namespace App\Mcp\Tools;

use App\Enums\SearchType;
use App\Mcp\Concerns\ResolvesMessagingContext;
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

#[Name('search-messages')]
#[Title('Keresés az üzenetekben')]
#[Description('Szabadszavas keresés a saját üzenetváltásaidban (amiket te küldtél vagy neked szóltak) a projekten belül, olvasottal együtt. A list-messages csak az olvasatlan bejövőket adja; ez az előzményt keresi vissza. Az üzeneteket nem jelöli olvasottnak.')]
#[IsReadOnly]
class SearchMessagesTool extends Tool
{
    use ResolvesMessagingContext;
    use SearchesIndex;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            ...$this->searchRules(),
            'project' => ['nullable', 'string'],
            'agent' => ['nullable', 'string'],
            'with' => ['nullable', 'string'],
        ]);

        $context = $this->resolveMessagingContext($validated);

        if (is_string($context)) {
            return Response::error($context);
        }

        [$self, $project] = $context;

        $counterpartId = null;

        if (! empty($validated['with'])) {
            $counterpart = $this->resolveAgent($validated['with']);

            if ($counterpart === null) {
                return Response::error("Nincs „{$validated['with']}” nevű agent. Használd a list-agents eszközt a nevekhez.");
            }

            $counterpartId = $counterpart->id;
        }

        $criteria = $this->searchCriteria(SearchCriteria::for(SearchType::Message), $validated)
            ->where('project_id', $project->id)
            // The agent's own correspondence only: it is sender or recipient.
            ->where('agent_ids', $self->id)
            ->where('agent_ids', $counterpartId);

        return $this->searchResponse($criteria, fn (SearchHit $hit, array $document): array => [
            'between' => $document['title'] ?? null,
            'sent_by_me' => ($document['sender_agent_id'] ?? null) === $self->id,
            'created_at' => $document['created_at'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->searchSchema($schema, 'A keresett kifejezés; az üzenetek szövegében keres.'),
            'with' => $schema->string()
                ->description('Opcionális: csak az ezzel az agenttel váltott üzenetek (név, slug vagy azonosító).'),
            ...$this->messagingContextSchema($schema),
        ];
    }
}
