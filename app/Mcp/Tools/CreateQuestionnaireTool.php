<?php

namespace App\Mcp\Tools;

use App\Enums\QuestionType;
use App\Mcp\Servers\QuestionnaireServer;
use App\Repositories\Contracts\AgentRepository;
use App\Repositories\Contracts\ProjectRepository;
use App\Services\QuestionnaireService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rules\Enum;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('create-questionnaire')]
#[Title('Kérdőív létrehozása')]
#[Description('Új kérdőív létrehozása a futásod projektjéhez, hogy strukturált választ kérj egy címzettől. Add meg a címet, opcionális leírást, a címzett e-mail címét és a kérdéseket. A kérdőív piszkozatként jön létre; a kiküldéshez utána a send-questionnaire eszközt használd. Ha a címzett e-mail címe egy ismert felhasználóé, a kitöltéshez be kell majd jelentkeznie.')]
class CreateQuestionnaireTool extends LoggedTool
{
    public function run(
        Request $request,
        QuestionnaireService $questionnaires,
        ProjectRepository $projects,
        AgentRepository $agents,
    ): Response {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'recipient_email' => ['required', 'email'],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*.label' => ['required', 'string', 'max:1000'],
            'questions.*.type' => ['nullable', new Enum(QuestionType::class)],
            'questions.*.options' => ['nullable', 'array'],
            'questions.*.options.*' => ['string'],
            'questions.*.required' => ['nullable', 'boolean'],
        ]);

        $projectId = QuestionnaireServer::currentProjectId();
        $agentId = QuestionnaireServer::currentAgentId();

        if ($projectId === null || $agentId === null) {
            return Response::error('Ez az eszköz csak egy agent-futásból használható (a projekt és a küldő agent a futásból jön).');
        }

        $project = $projects->find($projectId);
        $agent = $agents->find($agentId);

        if ($project === null || $agent === null) {
            return Response::error('A futás projektje vagy agentje már nem létezik.');
        }

        $questionnaire = $questionnaires->create(
            $project,
            $agent,
            [
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'recipient_email' => $validated['recipient_email'],
            ],
            $validated['questions'],
        );

        return Response::json([
            'message' => 'Kérdőív létrehozva (piszkozat). A kiküldéshez használd a send-questionnaire eszközt.',
            'questionnaire' => $questionnaire->toDisplayArray(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()
                ->description('A kérdőív címe (ez lesz a kiküldött levél tárgya is).')
                ->required(),
            'description' => $schema->string()
                ->description('Opcionális bevezető szöveg a címzettnek.'),
            'recipient_email' => $schema->string()
                ->description('A címzett e-mail címe. Ha egy ismert felhasználóé, a kitöltéshez be kell jelentkeznie; egyébként külső címzettként egy linkről tölti ki.')
                ->format('email')
                ->required(),
            'questions' => $schema->array()
                ->description('A kérdések listája, sorrendben.')
                ->items($schema->object([
                    'label' => $schema->string()
                        ->description('A kérdés szövege.')
                        ->required(),
                    'type' => $schema->string()
                        ->description('A kérdés típusa: text (rövid szöveg), textarea (hosszú szöveg), number (szám), boolean (igen/nem), choice (az options listából választ). Alapértelmezett: text.')
                        ->enum(array_map(fn (QuestionType $type): string => $type->value, QuestionType::cases())),
                    'options' => $schema->array()
                        ->description('A választható értékek, csak choice típusnál.')
                        ->items($schema->string()),
                    'required' => $schema->boolean()
                        ->description('Kötelező-e megválaszolni. Alapértelmezett: false.'),
                ]))
                ->required(),
        ];
    }
}
