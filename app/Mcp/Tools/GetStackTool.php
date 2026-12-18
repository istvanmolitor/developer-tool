<?php

namespace App\Mcp\Tools;

use App\Models\Project;
use App\Repositories\Contracts\StackRepository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('get-stack')]
#[Title('Technológiai stack lekérdezése')]
#[Description('Egy technológiai stack teljes adatait adja vissza: a rétegek (backend/frontend/adatbázis/tesztelés/infrastruktúra), a szabad szöveges irányelvek (guidelines) és a hozzárendelt projektek neve. A stacket a nevével vagy azonosítójával add meg a `stack` paraméterben.')]
class GetStackTool extends LoggedTool
{
    public function run(Request $request, StackRepository $stacks): Response
    {
        $input = $request->all();
        $identifier = is_scalar($input['stack'] ?? null) ? trim((string) $input['stack']) : '';

        if ($identifier === '') {
            return Response::error('Add meg a stack nevét vagy azonosítóját a `stack` paraméterben.');
        }

        $stack = $stacks->resolveByNameOrId($identifier);

        if ($stack === null) {
            return Response::error("Nincs „{$identifier}” nevű vagy azonosítójú stack.");
        }

        $stack->loadMissing('projects');

        return Response::json([
            'stack' => [
                'id' => $stack->id,
                'name' => $stack->name,
                'backend' => $stack->backend,
                'frontend' => $stack->frontend,
                'database' => $stack->database,
                'testing' => $stack->testing,
                'infra' => $stack->infra,
                'guidelines' => $stack->guidelines,
                'projects' => $stack->projects->map(fn (Project $project): string => $project->name)->all(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'stack' => $schema->string()
                ->description('A lekérdezendő stack neve vagy azonosítója.')
                ->required(),
        ];
    }
}
