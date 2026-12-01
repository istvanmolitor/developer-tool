<?php

namespace App\Mcp\Tools;

use App\Enums\SearchType;
use App\Mcp\Concerns\SearchesIndex;
use App\Mcp\Servers\MailServer;
use App\Models\Mailbox;
use App\Repositories\Contracts\MailboxRepository;
use App\Repositories\Contracts\PromptRunRepository;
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

#[Name('search-mail')]
#[Title('Keresés a levelezésben')]
#[Description('Szabadszavas keresés a hozzád rendelt postafiókok levelezésében (tárgy, levélszöveg, feladó/címzett), a beérkezett és az elküldött levelekben egyaránt. Így nézhetsz utána, mit írt vagy kért korábban ugyanaz a feladó, mielőtt válaszolsz.')]
#[IsReadOnly]
class SearchMailTool extends Tool
{
    use SearchesIndex;

    public function __construct(
        private PromptRunRepository $promptRuns,
        private MailboxRepository $mailboxes,
    ) {}

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            ...$this->searchRules(),
            'direction' => ['nullable', 'in:incoming,outgoing'],
            'unread_only' => ['nullable', 'boolean'],
        ]);

        $mailboxIds = $this->mailboxIds();

        if (is_string($mailboxIds)) {
            return Response::error($mailboxIds);
        }

        $criteria = $this->searchCriteria(SearchCriteria::for(SearchType::Mail), $validated)
            // Only the mail of the mailboxes assigned to this agent: the assignment
            // is what says whose correspondence this is.
            ->where('mailbox_id', $mailboxIds)
            ->where('direction', $validated['direction'] ?? null);

        if (($validated['unread_only'] ?? false) === true) {
            // Only an incoming mail carries the flag at all, so this narrows to those.
            $criteria->where('is_read', false);
        }

        return $this->searchResponse($criteria, fn (SearchHit $hit, array $document): array => [
            'subject' => $document['title'] ?? null,
            'direction' => $document['direction'] ?? null,
            'correspondent' => $document['extra'] ?? null,
            'mailbox_id' => $document['mailbox_id'] ?? null,
            'is_read' => $document['is_read'] ?? null,
            'date' => $document['created_at'] ?? null,
        ]);
    }

    /**
     * The mailboxes the run's agent may read, or the reason it may read none.
     *
     * @return list<int>|string
     */
    private function mailboxIds(): array|string
    {
        $promptRunId = (int) getenv(MailServer::PROMPT_RUN_ENV);

        if ($promptRunId <= 0) {
            return 'Ez az eszköz csak egy postafiókhoz rendelt agent futásából használható.';
        }

        $agent = $this->promptRuns->findWithAgentAndProject($promptRunId)?->agent;

        if ($agent === null) {
            return 'Ez az agent-futás nem tartozik agenthez, ezért nincs postafiókja.';
        }

        $ids = array_values(array_map(
            fn (Mailbox $mailbox): int => $mailbox->id,
            $this->mailboxes->forAgent($agent)->all(),
        ));

        if ($ids === []) {
            return 'Nincs hozzád rendelt postafiók, ezért nincs mit keresni.';
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->searchSchema($schema, 'A keresett kifejezés; a levelek tárgyában, szövegében és a feladó/címzett címében keres.'),
            'direction' => $schema->string()
                ->description('Opcionális irány-szűrő: incoming (beérkezett) vagy outgoing (elküldött).')
                ->enum(['incoming', 'outgoing']),
            'unread_only' => $schema->boolean()
                ->description('Csak az olvasatlan beérkezett levelek (alapértelmezett: false).'),
        ];
    }
}
