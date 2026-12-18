<?php

namespace App\Mcp\Tools;

use App\Models\Stack;
use App\Repositories\Contracts\StackRepository;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('list-stacks')]
#[Title('Technológiai stackek listázása')]
#[Description('Listázza az összes technológiai stacket (azonosító, név, a rétegek — backend/frontend/adatbázis/tesztelés/infrastruktúra — és hány projekt használja). A stackre a nevével vagy azonosítójával hivatkozz a többi eszközben.')]
class ListStacksTool extends LoggedTool
{
    public function run(Request $request, StackRepository $stacks): Response
    {
        $stacks = $stacks->allWithProjectCounts()
            ->map(fn (Stack $stack): array => [
                'id' => $stack->id,
                'name' => $stack->name,
                'backend' => $stack->backend,
                'frontend' => $stack->frontend,
                'database' => $stack->database,
                'testing' => $stack->testing,
                'infra' => $stack->infra,
                'projects_count' => $stack->projects_count,
            ])
            ->all();

        return Response::json(['stacks' => $stacks]);
    }
}
