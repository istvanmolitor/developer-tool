<?php

namespace App\Mcp\Tools;

use App\Mcp\Servers\QuestionnaireServer;
use App\Repositories\Contracts\QuestionnaireRepository;
use App\Services\QuestionnaireService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use RuntimeException;

#[Name('send-questionnaire')]
#[Title('Kérdőív kiküldése')]
#[Description('Egy korábban létrehozott kérdőív kiküldése a címzettnek e-mailben, a kitöltő linkkel. A levél a hozzád rendelt postafiókból megy ki. A kiküldés után a kérdőív „sent” állapotba kerül.')]
class SendQuestionnaireTool extends LoggedTool
{
    public function run(
        Request $request,
        QuestionnaireService $questionnaires,
        QuestionnaireRepository $repository,
    ): Response {
        $validated = $request->validate([
            'questionnaire_id' => ['required', 'integer'],
        ]);

        $questionnaire = $repository->findWithQuestions($validated['questionnaire_id']);

        $projectId = QuestionnaireServer::currentProjectId();

        if ($questionnaire === null || $projectId === null || $questionnaire->agentContext?->project_id !== $projectId) {
            return Response::error("Nincs {$validated['questionnaire_id']} azonosítójú kérdőív a projektedben.");
        }

        try {
            $questionnaire = $questionnaires->send($questionnaire);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::json([
            'message' => "A kérdőív kiküldve a(z) {$questionnaire->recipientEmail()} címre. Ha épp egy emberrel chatelsz, add meg neki a fill_url linket a válaszodban, hogy ott helyben ki tudja tölteni — ne sorold fel újra a kérdéseket.",
            'fill_url' => route('questionnaire.fill', $questionnaire->token),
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
                ->description('A kiküldendő kérdőív azonosítója (a create-questionnaire adja vissza).')
                ->required(),
        ];
    }
}
