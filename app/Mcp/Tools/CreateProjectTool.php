<?php

namespace App\Mcp\Tools;

use App\Repositories\Contracts\StackRepository;
use App\Services\ProjectService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('create-project')]
#[Title('Projekt létrehozása')]
#[Description('Új projekt létrehozása a projektek könyvtárában. Módok: "existing" (már meglévő, még nem regisztrált mappa, a `directory` paraméterrel), "new" (új üres mappa, a `name` kötelező), "git" (repó klónozása a `git_url`-ből; a név elhagyható, ekkor az URL-ből származik), "modernize" (legacy rendszerből: a `name` és a `legacy_git_url` kötelező, a régi rendszer a projekt `legacy/` mappájába klónozódik, a `stack` kötelező — az új rendszer ebben készül; a provisioning végén automatikusan létrejön egy feladat a legacy-analyst agentnek a `docs/legacy/` dokumentációhoz). A "new", "git" és "modernize" mappa előkészítése háttérben fut.')]
class CreateProjectTool extends LoggedTool
{
    public function __construct(
        private ProjectService $projects,
        private StackRepository $stacks,
    ) {}

    public function run(Request $request): Response
    {
        $input = $request->all();
        $input = array_merge($input, $this->projects->resolveNameAndPath($input));

        // Resolve the stack by name or id into the stack_id the rules expect.
        if (isset($input['stack']) && is_string($input['stack']) && trim($input['stack']) !== '') {
            $stack = $this->stacks->resolveByNameOrId(trim($input['stack']));

            if ($stack === null) {
                return Response::error("Nincs „{$input['stack']}” nevű vagy azonosítójú stack.");
            }

            $input['stack_id'] = $stack->id;
        }

        $validated = Validator::validate(
            $input,
            $this->projects->creationRules($input['mode'] ?? null),
            $this->projects->creationMessages(),
        );

        $project = $this->projects->createProject($validated);

        return Response::json([
            'message' => $project->provision_status->isInProgress()
                ? 'Projekt létrehozva, a mappa előkészítése a háttérben folyamatban van.'
                : 'Projekt létrehozva.',
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'path' => $project->path,
                'provision_status' => $project->provision_status->value,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'mode' => $schema->string()
                ->description('A létrehozás módja: existing = meglévő mappa (directory), new = új üres mappa (name), git = klónozás (git_url), modernize = legacy rendszerből (name + legacy_git_url + stack).')
                ->enum(['existing', 'new', 'git', 'modernize'])
                ->required(),
            'name' => $schema->string()
                ->description('A projekt (mappa) neve, perjel nélkül. "new" és "modernize" módban kötelező; "git" módban opcionális (alapból a repó neve); "existing" módban a directory a név.'),
            'directory' => $schema->string()
                ->description('Csak "existing" módban kötelező: a projektek könyvtárának egy még nem regisztrált mappája. A választható mappákhoz használd a list-project-directories eszközt.'),
            'git_url' => $schema->string()
                ->description('Opcionális, "git" módban: a klónozandó repó URL-je. Üresen hagyva üres mappa jön létre.'),
            'legacy_git_url' => $schema->string()
                ->description('Csak "modernize" módban, kötelező: a modernizálandó (legacy) rendszer repójának URL-je. A projekt `legacy/` mappájába klónozódik olvasható referenciaként.'),
            'stack' => $schema->string()
                ->description('Technológiai stack neve vagy azonosítója. "modernize" módban kötelező (az új rendszer ebben készül); egyébként opcionális.'),
            'description' => $schema->string()
                ->description('Opcionális leírás a projekthez.'),
        ];
    }
}
