<?php

namespace App\Mcp\Tools;

use App\Enums\QuestionnaireStatus;
use App\Mcp\Servers\QuestionnaireServer;
use App\Models\Questionnaire;
use App\Repositories\Contracts\ProjectRepository;
use App\Repositories\Contracts\QuestionnaireRepository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rules\Enum;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('list-questionnaires')]
#[Title('Kérdőívek listázása')]
#[Description('A futásod projektjének kérdőívei, legújabb elöl. Opcionálisan szűrhetsz státuszra: draft, sent, answered, approved.')]
class ListQuestionnairesTool extends LoggedTool
{
    public function run(
        Request $request,
        QuestionnaireRepository $repository,
        ProjectRepository $projects,
    ): Response {
        $validated = $request->validate([
            'status' => ['nullable', new Enum(QuestionnaireStatus::class)],
        ]);

        $projectId = QuestionnaireServer::currentProjectId();
        $project = $projectId === null ? null : $projects->find($projectId);

        if ($project === null) {
            return Response::error('Ez az eszköz csak egy agent-futásból használható.');
        }

        $status = isset($validated['status']) ? QuestionnaireStatus::from($validated['status']) : null;

        $questionnaires = $repository->forProject($project, $status);

        return Response::json([
            'questionnaires' => $questionnaires
                ->map(fn (Questionnaire $questionnaire): array => [
                    'id' => $questionnaire->id,
                    'title' => $questionnaire->title,
                    'recipient_email' => $questionnaire->recipientEmail(),
                    'status' => $questionnaire->status->value,
                    'status_label' => $questionnaire->status->label(),
                    'questions_count' => $questionnaire->questions_count,
                    'created_at' => $questionnaire->created_at?->toIso8601String(),
                ])
                ->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()
                ->description('Opcionális státusz-szűrő.')
                ->enum(array_map(fn (QuestionnaireStatus $status): string => $status->value, QuestionnaireStatus::cases())),
        ];
    }
}
