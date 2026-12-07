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
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The recipient's side of a questionnaire, reached through the token link.
 *
 * It lives outside the authenticated area: an external recipient opens it with
 * the token alone, while a questionnaire addressed to a known user requires that
 * user to be logged in (see {@see guardRecipient()}). The recipient saves their
 * answers as a draft and submits them; neither acts on them — an internal user
 * approves them afterwards.
 */
class PublicQuestionnaireController extends Controller
{
    /**
     * The fill-in form (or a closed-state view once it is no longer editable).
     */
    public function show(Questionnaire $questionnaire): Response|RedirectResponse
    {
        if ($guard = $this->guardRecipient($questionnaire)) {
            return $guard;
        }

        $questionnaire->load('questions');

        return Inertia::render('Questionnaires/Public/Fill', [
            'token' => $questionnaire->token,
            'questionnaire' => $questionnaire->toDisplayArray(),
            'editable' => $questionnaire->status->isEditableByRecipient(),
        ]);
    }

    /**
     * Save the answers as a draft. Nothing is acted on.
     */
    public function save(SaveQuestionnaireAnswersRequest $request, Questionnaire $questionnaire, QuestionnaireService $questionnaires): RedirectResponse
    {
        if ($guard = $this->guardRecipient($questionnaire)) {
            return $guard;
        }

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
     * Submit the answers: persist them and mark the questionnaire as answered,
     * waiting for internal approval.
     */
    public function submit(SaveQuestionnaireAnswersRequest $request, Questionnaire $questionnaire, QuestionnaireService $questionnaires): RedirectResponse
    {
        if ($guard = $this->guardRecipient($questionnaire)) {
            return $guard;
        }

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

        $this->toast('Köszönjük, a válaszokat beküldted.');

        return redirect()->route('questionnaire.fill', $questionnaire->token);
    }

    /**
     * Enforce who may open the form: a questionnaire addressed to a known user
     * requires that user to be logged in; an external recipient needs only the
     * token. Returns a redirect to login when a guest hits a user-bound form, or
     * aborts 403 when the wrong user is logged in; null means access is allowed.
     */
    private function guardRecipient(Questionnaire $questionnaire): ?RedirectResponse
    {
        $recipient = $questionnaire->recipientUser();

        if ($recipient === null) {
            return null;
        }

        if (! auth()->check()) {
            return redirect()->guest(route('login'));
        }

        abort_unless(auth()->id() === $recipient->id, HttpResponse::HTTP_FORBIDDEN, 'Ez a kérdőív nem neked szól.');

        return null;
    }
}
