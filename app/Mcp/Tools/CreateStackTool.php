<?php

namespace App\Mcp\Tools;

use App\Repositories\Contracts\StackRepository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('create-stack')]
#[Title('Technológiai stack létrehozása')]
#[Description('Új, újrahasznosítható technológiai stack (preset) létrehozása: egy név és a rétegek egysoros leírása (backend/frontend/adatbázis/tesztelés/infrastruktúra), plusz opcionálisan hosszabb szabad szöveges irányelvek (guidelines). A stacket utána projektekhez lehet rendelni (assign-stack vagy create-project), és a projekt CLAUDE.md-jébe íródik. A név egyedi.')]
class CreateStackTool extends LoggedTool
{
    public function __construct(
        private StackRepository $stacks,
    ) {}

    public function run(Request $request): Response
    {
        $validated = Validator::validate($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('stacks', 'name')],
            'backend' => ['nullable', 'string', 'max:255'],
            'frontend' => ['nullable', 'string', 'max:255'],
            'database' => ['nullable', 'string', 'max:255'],
            'testing' => ['nullable', 'string', 'max:255'],
            'infra' => ['nullable', 'string', 'max:255'],
            'guidelines' => ['nullable', 'string', 'max:5000'],
        ]);

        $stack = $this->stacks->create($validated);

        return Response::json([
            'message' => 'Stack létrehozva.',
            'stack' => [
                'id' => $stack->id,
                'name' => $stack->name,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()
                ->description('A stack egyedi neve (pl. "Laravel + Vue").')
                ->required(),
            'backend' => $schema->string()
                ->description('Opcionális: a backend réteg egysoros leírása (pl. "Laravel 11, PHP 8.3").'),
            'frontend' => $schema->string()
                ->description('Opcionális: a frontend réteg egysoros leírása (pl. "Vue 3 + Inertia").'),
            'database' => $schema->string()
                ->description('Opcionális: az adatbázis réteg egysoros leírása (pl. "MySQL 8").'),
            'testing' => $schema->string()
                ->description('Opcionális: a tesztelési réteg egysoros leírása (pl. "Pest").'),
            'infra' => $schema->string()
                ->description('Opcionális: az infrastruktúra egysoros leírása (pl. "Docker, Laravel Cloud").'),
            'guidelines' => $schema->string()
                ->description('Opcionális: hosszabb, szabad szöveges konvenciók/irányelvek, amelyek változtatás nélkül a projekt CLAUDE.md-jébe kerülnek.'),
        ];
    }
}
