<?php

namespace App\Mcp\Tools;

use App\Mcp\Servers\QuestionnaireServer;
use App\Repositories\Contracts\QuestionnaireRepository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('get-questionnaire')]
#[Title('Kérdőív lekérdezése')]
#[Description('Egy kérdőív állapotának és kérdéseinek lekérdezése. Ha a kérdőívet már kitöltötték és jóváhagyták (approved), a válaszok is megjelennek a kérdéseknél. Ezzel ellenőrizheted, megjött-e már a válasz.')]
class GetQuestionnaireTool extends LoggedTool
{
    public function run(Request $request, QuestionnaireRepository $repository): Response
    {
        $validated = $request->validate([
            'questionnaire_id' => ['required', 'integer'],
        ]);

        $questionnaire = $repository->findWithQuestions($validated['questionnaire_id']);

        $projectId = QuestionnaireServer::currentProjectId();

        if ($questionnaire === null || $projectId === null || $questionnaire->agentContext?->project_id !== $projectId) {
            return Response::error("Nincs {$validated['questionnaire_id']} azonosítójú kérdőív a projektedben.");
        }

        return Response::json([
            'questionnaire' => $questionnaire->toDisplayArray(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'questionnaire_id' => $schema->integer()
                ->description('A lekérdezendő kérdőív azonosítója.')
                ->required(),
        ];
    }
}
