<?php

namespace App\Services;

use App\Enums\QuestionnaireStatus;
use App\Enums\QuestionType;
use App\Models\AgentContext;
use App\Models\Mailbox;
use App\Models\Questionnaire;
use App\Models\QuestionnaireQuestion;
use App\Models\User;
use App\Repositories\Contracts\MailAddressRepository;
use App\Repositories\Contracts\PromptRepository;
use App\Repositories\Contracts\QuestionnaireRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Single entry point for creating and progressing questionnaires.
 *
 * The lifecycle: an agent {@see create()}s a questionnaire (draft) and
 * {@see send()}s a token link to the recipient by e-mail. The recipient
 * {@see saveAnswers()} (a draft that does nothing) and {@see submit()}s them
 * (answered). An internal user {@see approve()}s the answers, which queues a run
 * for the sending agent with the answers — the only step that acts on them.
 */
class QuestionnaireService
{
    /**
     * Slug of the prompt that hands the approved answers to the sending agent.
     */
    private const PROMPT_SLUG = 'questionnaire-answers';

    public function __construct(
        private QuestionnaireRepository $questionnaires,
        private ClaudePromptRunner $runner,
        private MailboxService $mailboxes,
        private PromptRepository $prompts,
        private MailAddressRepository $mailAddresses,
    ) {}

    /**
     * Create a draft questionnaire in the given agent context with its questions.
     *
     * The context is the anchor: the project, the sending agent and the task (if
     * any) are read from it on demand. Whether the recipient is a known user — who
     * must then log in to fill the form in — is resolved from the address later.
     *
     * @param  array<string, mixed>  $attributes  recipient_email, title, description
     * @param  list<array<string, mixed>>  $questions  each: label, type?, options?, required?
     */
    public function create(AgentContext $context, array $attributes, array $questions): Questionnaire
    {
        return DB::transaction(function () use ($context, $attributes, $questions): Questionnaire {
            $address = $this->mailAddresses->remember((string) $attributes['recipient_email']);

            if ($address === null) {
                throw new RuntimeException('A kérdőívhez érvényes címzett e-mail cím kell.');
            }

            // Context, recipient, token and status are guarded, so they are set directly.
            $questionnaire = new Questionnaire([
                'title' => $attributes['title'],
                'description' => $attributes['description'] ?? null,
            ]);
            $questionnaire->agent_context_id = $context->id;
            $questionnaire->recipient_mail_address_id = $address->id;
            $questionnaire->token = $this->uniqueToken();
            $questionnaire->status = QuestionnaireStatus::Draft;

            $questionnaire = $this->questionnaires->save($questionnaire);
            $questionnaire->setRelation('agentContext', $context);
            $questionnaire->setRelation('recipientMailAddress', $address);

            foreach ($questions as $index => $question) {
                $questionnaire->questions()->create([
                    'label' => $question['label'],
                    'type' => $question['type'] ?? QuestionType::Text->value,
                    'options' => $question['options'] ?? null,
                    'required' => (bool) ($question['required'] ?? false),
                    'position' => $index,
                ]);
            }

            $questionnaire->load('questions');

            return $questionnaire;
        });
    }

    /**
     * E-mail the fill-in link to the recipient from the sending agent's mailbox
     * and mark the questionnaire as sent.
     *
     * @throws RuntimeException When the questionnaire has no sending agent with a mailbox.
     */
    public function send(Questionnaire $questionnaire): Questionnaire
    {
        $this->emailLink($questionnaire);

        $questionnaire->forceFill([
            'status' => QuestionnaireStatus::Sent,
            'sent_at' => now(),
        ]);

        return $this->questionnaires->save($questionnaire);
    }

    /**
     * Re-send the fill-in link to the recipient (e.g. they lost it or did not
     * respond). The answered state is preserved — only a draft is promoted to
     * sent; an already-answered questionnaire keeps its status so it can still be
     * approved. An approved questionnaire has already been handed off, so its link
     * is not re-sent.
     *
     * @throws RuntimeException When the questionnaire is approved, or has no sending agent with a mailbox.
     */
    public function resend(Questionnaire $questionnaire): Questionnaire
    {
        if ($questionnaire->status === QuestionnaireStatus::Approved) {
            throw new RuntimeException('Egy már jóváhagyott kérdőív linkje nem küldhető ki újra.');
        }

        $this->emailLink($questionnaire);

        $questionnaire->forceFill([
            'status' => $questionnaire->status === QuestionnaireStatus::Draft
                ? QuestionnaireStatus::Sent
                : $questionnaire->status,
            'sent_at' => now(),
        ]);

        return $this->questionnaires->save($questionnaire);
    }

    /**
     * Open a questionnaire for in-app filling by a logged-in internal user, without
     * e-mailing a link. This is the counterpart to {@see send()}: it needs no
     * sending-agent mailbox, so a questionnaire can be filled from inside the app
     * even when no mailbox is configured. A draft is promoted to sent so its
     * answers become editable; a sent or answered one is left untouched; an already
     * approved one has been handed off and cannot be reopened.
     *
     * @throws RuntimeException When the questionnaire has already been approved.
     */
    public function openForFilling(Questionnaire $questionnaire): Questionnaire
    {
        if ($questionnaire->status === QuestionnaireStatus::Approved) {
            throw new RuntimeException('Egy már jóváhagyott kérdőív nem tölthető ki újra.');
        }

        if ($questionnaire->status === QuestionnaireStatus::Draft) {
            $questionnaire->forceFill([
                'status' => QuestionnaireStatus::Sent,
                'sent_at' => $questionnaire->sent_at ?? now(),
            ]);

            $this->questionnaires->save($questionnaire);
        }

        return $questionnaire;
    }

    /**
     * E-mail the fill-in link to the recipient from the sending agent's mailbox.
     *
     * @throws RuntimeException When the questionnaire has no sending agent with a mailbox.
     */
    private function emailLink(Questionnaire $questionnaire): void
    {
        $mailbox = $this->resolveMailbox($questionnaire);

        $link = $questionnaire->fillUrl();
        $body = $this->invitationBody($questionnaire, $link);

        $this->mailboxes->send($mailbox, (string) $questionnaire->recipientEmail(), $questionnaire->title, $body);
    }

    /**
     * Save the recipient's answers as a draft. This does nothing on its own — the
     * answers are only acted on once approved.
     *
     * @param  array<int, string|null>  $answers  question id => answer
     *
     * @throws RuntimeException When the questionnaire is no longer open for editing.
     */
    public function saveAnswers(Questionnaire $questionnaire, array $answers): void
    {
        $this->assertEditable($questionnaire);

        $questionnaire->questions->each(function (QuestionnaireQuestion $question) use ($answers): void {
            if (array_key_exists($question->id, $answers)) {
                $question->forceFill(['answer' => $this->normalizeAnswer($answers[$question->id])]);
                $question->save();
            }
        });
    }

    /**
     * The recipient's "I'm done" step: persist the answers and mark the
     * questionnaire as answered, waiting for internal approval. Still no run.
     *
     * @param  array<int, string|null>  $answers  question id => answer
     *
     * @throws RuntimeException When the questionnaire is no longer open for editing.
     */
    public function submit(Questionnaire $questionnaire, array $answers): Questionnaire
    {
        $this->assertEditable($questionnaire);

        $this->saveAnswers($questionnaire, $answers);

        $questionnaire->forceFill([
            'status' => QuestionnaireStatus::Answered,
            'answered_at' => now(),
        ]);

        return $this->questionnaires->save($questionnaire);
    }

    /**
     * Internal approval: queue a run for the sending agent with the answers, so it
     * can carry on, and record who approved it when.
     *
     * @throws RuntimeException When the questionnaire is not awaiting approval or has no sending agent.
     */
    public function approve(Questionnaire $questionnaire, User $approver): Questionnaire
    {
        if (! $questionnaire->status->isApprovable()) {
            throw new RuntimeException('Ez a kérdőív jelenleg nem hagyható jóvá.');
        }

        $context = $questionnaire->agentContext;

        if ($context === null || $context->agent === null) {
            throw new RuntimeException('A kérdőívhez nincs küldő agent, ezért nem adható át.');
        }

        return DB::transaction(function () use ($questionnaire, $approver, $context): Questionnaire {
            // Hand the answers back in the context the questionnaire was asked from,
            // so the agent carries on the same conversation (and task, if any).
            $run = $this->runner->queueInContext($context, $this->agentPrompt($questionnaire));

            $questionnaire->forceFill([
                'status' => QuestionnaireStatus::Approved,
                'approved_by_user_id' => $approver->id,
                'approved_at' => now(),
                'prompt_run_id' => $run->id,
            ]);

            return $this->questionnaires->save($questionnaire);
        });
    }

    /**
     * The prompt that hands the approved answers to the agent. The text lives in
     * the prompts table (see the `PromptSeeder`); this only fills its placeholders.
     */
    private function agentPrompt(Questionnaire $questionnaire): string
    {
        return $this->prompts->bySlugOrFail(self::PROMPT_SLUG)->render([
            'questionnaire_id' => $questionnaire->id,
            'title' => $questionnaire->title,
            'project_name' => (string) $questionnaire->project()?->name,
            'recipient' => (string) $questionnaire->recipientEmail(),
            'answers' => $this->answersBlock($questionnaire),
        ]);
    }

    /**
     * The question/answer pairs as a readable block for the agent prompt.
     */
    private function answersBlock(Questionnaire $questionnaire): string
    {
        return $questionnaire->questions
            ->map(function (QuestionnaireQuestion $question): string {
                $answer = trim((string) $question->answer);

                return "- {$question->label}\n  {$answer}";
            })
            ->implode("\n");
    }

    /**
     * The invitation e-mail body: a short note and the fill-in link.
     */
    private function invitationBody(Questionnaire $questionnaire, string $link): string
    {
        $intro = trim((string) $questionnaire->description);

        $lines = ["Kérjük, töltsd ki a(z) „{$questionnaire->title}” kérdőívet."];

        if ($intro !== '') {
            $lines[] = '';
            $lines[] = $intro;
        }

        $lines[] = '';
        $lines[] = 'A kérdőív az alábbi linken érhető el:';
        $lines[] = $link;

        if ($questionnaire->requiresLogin()) {
            $lines[] = '';
            $lines[] = 'A kitöltéshez be kell jelentkezned.';
        }

        return implode("\n", $lines);
    }

    /**
     * The mailbox the invitation goes out from: the sending agent's own.
     *
     * @throws RuntimeException When there is no sending agent with a mailbox.
     */
    private function resolveMailbox(Questionnaire $questionnaire): Mailbox
    {
        $agent = $questionnaire->sendingAgent();

        $mailbox = $agent?->mailboxes()->first();

        if ($mailbox === null) {
            throw new RuntimeException('A kérdőívet küldő agentnek nincs postafiókja, ezért nem küldhető ki.');
        }

        return $mailbox;
    }

    /**
     * @throws RuntimeException
     */
    private function assertEditable(Questionnaire $questionnaire): void
    {
        if (! $questionnaire->status->isEditableByRecipient()) {
            throw new RuntimeException('Ez a kérdőív már nem tölthető ki.');
        }
    }

    /**
     * Trim an incoming answer to a clean string, treating blanks as no answer.
     */
    private function normalizeAnswer(mixed $answer): ?string
    {
        if ($answer === null) {
            return null;
        }

        $answer = trim((string) $answer);

        return $answer === '' ? null : $answer;
    }

    /**
     * A link token not already in use.
     */
    private function uniqueToken(): string
    {
        do {
            $token = Str::random(64);
        } while ($this->questionnaires->findByToken($token) !== null);

        return $token;
    }
}
