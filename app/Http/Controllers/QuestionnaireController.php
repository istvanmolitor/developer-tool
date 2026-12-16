<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveQuestionnaireAnswersRequest;
use App\Models\Questionnaire;
use App\Models\QuestionnaireQuestion;
use App\Services\QuestionnaireService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The internal side of questionnaires: review the answers a recipient submitted
 * and approve them, which hands them to the sending agent in a new run.
 */
class QuestionnaireController extends Controller
{
    /**
     * Every questionnaire, newest first, with the ones awaiting approval surfaced.
     */
    public function index(): Response
    {
        $questionnaires = Questionnaire::query()
            ->with(['agentContext.project:id,name', 'recipientMailAddress:id,mail'])
            ->withCount('questions')
            ->latest()
            ->get()
            ->map(fn (Questionnaire $questionnaire): array => [
                'id' => $questionnaire->id,
                'title' => $questionnaire->title,
                'project' => $questionnaire->project()?->name,
                'recipient_email' => $questionnaire->recipientEmail(),
                'status' => $questionnaire->status->value,
                'status_label' => $questionnaire->status->label(),
                'questions_count' => $questionnaire->questions_count,
                'created_at' => $questionnaire->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Questionnaires/Index', [
            'questionnaires' => $questionnaires,
        ]);
    }

    /**
     * Review a single questionnaire: its questions, the submitted answers and who
     * is involved. The approve button shows when it is awaiting approval.
     */
    public function show(Questionnaire $questionnaire): Response
    {
        $questionnaire->load([
            'questions',
            'agentContext.project:id,name',
            'agentContext.agent:id,name',
            'agentContext.task:id,title',
            'recipientMailAddress',
            'approvedByUser:id,name',
        ]);

        $task = $questionnaire->task();

        return Inertia::render('Questionnaires/Show', [
            'questionnaire' => array_merge($questionnaire->toDisplayArray(), [
                'sending_agent' => $questionnaire->sendingAgent()?->name,
                'recipient_name' => $questionnaire->recipientUser()?->name,
                'approved_by' => $questionnaire->approvedByUser?->name,
                'context_id' => $questionnaire->agent_context_id,
                'task_id' => $task?->id,
                'task_title' => $task?->title,
            ]),
            'canApprove' => $questionnaire->status->isApprovable(),
        ]);
    }

    /**
     * Fill the questionnaire in-app as a logged-in user, instead of the recipient
     * following the token link e-mailed to them. Opening it readies a draft for
     * filling (without e-mailing anything); an approved one cannot be filled and
     * sends the user back to the review view.
     */
    public function fill(Questionnaire $questionnaire, QuestionnaireService $questionnaires): Response|RedirectResponse
    {
        try {
            $questionnaire = $questionnaires->openForFilling($questionnaire);
        } catch (RuntimeException $exception) {
            $this->toast($exception->getMessage(), 'error');

            return redirect()->route('questionnaires.show', $questionnaire);
        }

        $questionnaire->load('questions');

        return Inertia::render('Questionnaires/Fill', [
            'questionnaire' => $questionnaire->toDisplayArray(),
            'editable' => $questionnaire->status->isEditableByRecipient(),
        ]);
    }

    /**
     * Save the in-app answers as a draft. Nothing is acted on until submission and
     * approval.
     */
    public function saveFill(SaveQuestionnaireAnswersRequest $request, Questionnaire $questionnaire, QuestionnaireService $questionnaires): RedirectResponse
    {
        $questionnaire->load('questions');

        try {
            $questionnaires->saveAnswers($questionnaire, $request->answers());
        } catch (RuntimeException $exception) {
            $this->toast($exception->getMessage(), 'error');

            return back();
        }

        $this->toast('A válaszok elmentve. Amíg be nem küldöd, bármikor módosíthatod.');

        return back();
    }

    /**
     * Submit the in-app answers: persist them and mark the questionnaire as
     * answered, ready for approval.
     */
    public function submitFill(SaveQuestionnaireAnswersRequest $request, Questionnaire $questionnaire, QuestionnaireService $questionnaires): RedirectResponse
    {
        $questionnaire->load('questions');
        $answers = $request->answers();

        // Required questions must be answered before the form can be submitted.
        $missing = $questionnaire->questions
            ->filter(fn (QuestionnaireQuestion $question): bool => $question->required
                && trim((string) ($answers[$question->id] ?? '')) === '')
            ->mapWithKeys(fn (QuestionnaireQuestion $question): array => [
                "answers.{$question->id}" => 'Ez a kérdés kötelező.',
            ])
            ->all();

        if ($missing !== []) {
            return back()->withErrors($missing);
        }

        try {
            $questionnaires->submit($questionnaire, $answers);
        } catch (RuntimeException $exception) {
            $this->toast($exception->getMessage(), 'error');

            return back();
        }

        $this->toast('A válaszokat beküldted. Most már jóváhagyható.');

        return redirect()->route('questionnaires.show', $questionnaire);
    }

    /**
     * Re-send the fill-in link to the recipient.
     */
    public function resend(Questionnaire $questionnaire, QuestionnaireService $questionnaires): RedirectResponse
    {
        try {
            $questionnaires->resend($questionnaire);
        } catch (RuntimeException $exception) {
            $this->toast($exception->getMessage(), 'error');

            return back();
        }

        $this->toast("A kérdőív linkje újraküldve a(z) {$questionnaire->recipientEmail()} címre.");

        return back();
    }

    /**
     * Approve the answers and hand them to the sending agent in a new run.
     */
    public function approve(Questionnaire $questionnaire, QuestionnaireService $questionnaires): RedirectResponse
    {
        try {
            $questionnaire = $questionnaires->approve($questionnaire, auth()->user());
        } catch (RuntimeException $exception) {
            $this->toast($exception->getMessage(), 'error');

            return back();
        }

        $this->toast("Jóváhagyva. A küldő agent elindult a válaszokkal (futás #{$questionnaire->prompt_run_id}).");

        return redirect()->route('questionnaires.show', $questionnaire);
    }
}
