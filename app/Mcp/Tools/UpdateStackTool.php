<?php

namespace App\Mcp\Tools;

use App\Models\Project;
use App\Models\Stack;
use App\Repositories\Contracts\StackRepository;
use App\Services\ProjectStackWriter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('update-stack')]
#[Title('Technológiai stack módosítása')]
#[Description('Egy meglévő technológiai stack mezőinek módosítása. A `stack` paraméterrel választod ki (név vagy azonosító); a többi mezőből csak azokat módosítja, amelyeket megadsz (részleges frissítés). Üres érték egy réteg- vagy irányelv-mezőnél törli azt. A módosítás után a stacket használó MINDEN projekt CLAUDE.md-je automatikusan újraíródik.')]
class UpdateStackTool extends LoggedTool
{
    /** @var list<string> */
    private const NULLABLE_FIELDS = ['backend', 'frontend', 'database', 'testing', 'infra', 'guidelines'];

    public function __construct(
        private StackRepository $stacks,
        private ProjectStackWriter $stackWriter,
    ) {}

    public function run(Request $request): Response
    {
        $input = $request->all();
        $identifier = is_scalar($input['stack'] ?? null) ? trim((string) $input['stack']) : '';

        if ($identifier === '') {
            return Response::error('Add meg a módosítandó stack nevét vagy azonosítóját a `stack` paraméterben.');
        }

        $stack = $this->stacks->resolveByNameOrId($identifier);

        if ($stack === null) {
            return Response::error("Nincs „{$identifier}” nevű vagy azonosítójú stack.");
        }

        // Only validate (and so only touch) the fields actually supplied — a
        // partial update. `name` keeps its uniqueness check, ignoring this row.
        $rules = [];

        if (array_key_exists('name', $input)) {
            $rules['name'] = ['required', 'string', 'max:255', Rule::unique('stacks', 'name')->ignore($stack->id)];
        }

        foreach (self::NULLABLE_FIELDS as $field) {
            if (array_key_exists($field, $input)) {
                $rules[$field] = ['nullable', 'string', 'max:'.($field === 'guidelines' ? 5000 : 255)];
            }
        }

        if ($rules === []) {
            return Response::error('Adj meg legalább egy módosítandó mezőt (name, backend, frontend, database, testing, infra vagy guidelines).');
        }

        $validated = Validator::validate($input, $rules);

        // Empty string on a nullable field means "clear it".
        foreach (self::NULLABLE_FIELDS as $field) {
            if (array_key_exists($field, $validated) && trim((string) $validated[$field]) === '') {
                $validated[$field] = null;
            }
        }

        $this->stacks->update($stack, $validated);

        // The stack's fields changed, so refresh the CLAUDE.md of every project
        // that uses it — exactly as the admin UI does.
        $this->rewriteAssignedProjects($stack);

        return Response::json([
            'message' => 'Stack frissítve.',
            'stack' => [
                'id' => $stack->id,
                'name' => $stack->name,
            ],
        ]);
    }

    /**
     * Re-write the stack block in the CLAUDE.md of every project assigned to the
     * stack.
     */
    private function rewriteAssignedProjects(Stack $stack): void
    {
        $stack->loadMissing('projects');

        foreach ($stack->projects as $project) {
            /** @var Project $project */
            $project->setRelation('stack', $stack);
            $this->stackWriter->write($project);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'stack' => $schema->string()
                ->description('A módosítandó stack neve vagy azonosítója.')
                ->required(),
            'name' => $schema->string()
                ->description('Opcionális: új, egyedi név.'),
            'backend' => $schema->string()
                ->description('Opcionális: a backend réteg egysoros leírása. Üres érték törli.'),
            'frontend' => $schema->string()
                ->description('Opcionális: a frontend réteg egysoros leírása. Üres érték törli.'),
            'database' => $schema->string()
                ->description('Opcionális: az adatbázis réteg egysoros leírása. Üres érték törli.'),
            'testing' => $schema->string()
                ->description('Opcionális: a tesztelési réteg egysoros leírása. Üres érték törli.'),
            'infra' => $schema->string()
                ->description('Opcionális: az infrastruktúra egysoros leírása. Üres érték törli.'),
            'guidelines' => $schema->string()
                ->description('Opcionális: hosszabb, szabad szöveges irányelvek. Üres érték törli.'),
        ];
    }
}
