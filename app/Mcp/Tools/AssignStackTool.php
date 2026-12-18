<?php

namespace App\Mcp\Tools;

use App\Repositories\Contracts\ProjectRepository;
use App\Repositories\Contracts\StackRepository;
use App\Services\ProjectStackWriter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('assign-stack')]
#[Title('Stack hozzárendelése projekthez')]
#[Description('Egy MEGLÉVŐ projekt technológiai stackjét állítja be vagy módosítja: a `project` a projekt neve/azonosítója, a `stack` a hozzárendelendő stack neve/azonosítója (üres érték leveszi a stacket), a `notes` opcionális projekt-specifikus megjegyzés. A változás azonnal átíródik a projekt CLAUDE.md-jébe. FIGYELEM: ha egy fejlesztési kérés a projektétől ELTÉRŐ stacket igényel, ne ezzel írd át a futó projekt stackjét — inkább NYISS ÚJ PROJEKTET a megfelelő stackkel (projects szerver, create-project a `stack` paraméterrel). Ez az eszköz arra való, hogy egy stack nélkül létrejött vagy rosszul beállított projekt stackjét rendbe tedd.')]
class AssignStackTool extends LoggedTool
{
    public function __construct(
        private ProjectRepository $projects,
        private StackRepository $stacks,
        private ProjectStackWriter $stackWriter,
    ) {}

    public function run(Request $request): Response
    {
        $input = $request->all();

        $projectIdentifier = is_scalar($input['project'] ?? null) ? trim((string) $input['project']) : '';

        if ($projectIdentifier === '') {
            return Response::error('Add meg a projekt nevét vagy azonosítóját a `project` paraméterben.');
        }

        $project = $this->projects->resolveByNameOrId($projectIdentifier);

        if ($project === null) {
            return Response::error("Nincs „{$projectIdentifier}” nevű vagy azonosítójú projekt.");
        }

        $attributes = [];

        if (array_key_exists('stack', $input)) {
            $stackIdentifier = is_scalar($input['stack']) ? trim((string) $input['stack']) : '';

            if ($stackIdentifier === '') {
                // Explicit empty value clears the assignment.
                $attributes['stack_id'] = null;
            } else {
                $stack = $this->stacks->resolveByNameOrId($stackIdentifier);

                if ($stack === null) {
                    return Response::error("Nincs „{$stackIdentifier}” nevű vagy azonosítójú stack.");
                }

                $attributes['stack_id'] = $stack->id;
            }
        }

        if (array_key_exists('notes', $input)) {
            $validated = Validator::validate($input, ['notes' => ['nullable', 'string', 'max:5000']]);
            $notes = trim((string) ($validated['notes'] ?? ''));
            $attributes['stack_notes'] = $notes === '' ? null : $notes;
        }

        if ($attributes === []) {
            return Response::error('Adj meg legalább egy módosítandó mezőt: `stack` (a hozzárendelendő stack, vagy üres a levételhez) vagy `notes`.');
        }

        $this->projects->update($project, $attributes);

        // Propagate the new stack into the project's CLAUDE.md, exactly as the
        // project-edit screen does.
        $this->stackWriter->write($project->load('stack'));

        return Response::json([
            'message' => 'A projekt stackje frissítve.',
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'stack' => $project->stack?->name,
                'stack_notes' => $project->stack_notes,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()
                ->description('Annak a projektnek a neve vagy azonosítója, amelynek a stackjét beállítod.')
                ->required(),
            'stack' => $schema->string()
                ->description('A hozzárendelendő stack neve vagy azonosítója. Üres érték leveszi a projekt stackjét.'),
            'notes' => $schema->string()
                ->description('Opcionális projekt-specifikus megjegyzés, amely a stack mellé a projekt CLAUDE.md-jébe kerül. Üres érték törli.'),
        ];
    }
}
