<?php

namespace App\Models;

use App\Enums\QuestionnaireStatus;
use Carbon\CarbonImmutable;
use Database\Factories\QuestionnaireFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A questionnaire an agent sends to a recipient to collect structured answers it
 * needs before it can carry on. The recipient fills it in and submits the
 * answers (which do nothing on their own); once an internal user approves them,
 * the sending agent is handed the answers in a new run of the same context.
 *
 * It hangs off the agent context it was created in — the single anchor that gives
 * its project, its sending agent and (when the run works a task) its task — and
 * off a {@see MailAddress} for the recipient. Neither the project, the agent, the
 * recipient e-mail nor "is the recipient a known user" is stored again here.
 *
 * @property int $id
 * @property int $agent_context_id
 * @property int $recipient_mail_address_id
 * @property string $title
 * @property string|null $description
 * @property string $token
 * @property QuestionnaireStatus $status
 * @property int|null $prompt_run_id
 * @property int|null $approved_by_user_id
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $answered_at
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read AgentContext|null $agentContext
 * @property-read MailAddress|null $recipientMailAddress
 * @property-read User|null $approvedByUser
 * @property-read PromptRun|null $promptRun
 * @property-read Collection<int, QuestionnaireQuestion> $questions
 */
class Questionnaire extends Model
{
    /** @use HasFactory<QuestionnaireFactory> */
    use HasFactory;

    protected $fillable = [
        'title',
        'description',
    ];

    /**
     * Memoized recipient-user lookup: resolved once from the address, since the
     * guard and the review page both ask for it.
     */
    private ?User $recipientUser = null;

    private bool $recipientUserResolved = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => QuestionnaireStatus::class,
            'sent_at' => 'datetime',
            'answered_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * The agent context the questionnaire was created in: its project, sending
     * agent and (when it works a task) its task are all reached through this.
     *
     * @return BelongsTo<AgentContext, $this>
     */
    public function agentContext(): BelongsTo
    {
        return $this->belongsTo(AgentContext::class);
    }

    /**
     * The recipient's e-mail address.
     *
     * @return BelongsTo<MailAddress, $this>
     */
    public function recipientMailAddress(): BelongsTo
    {
        return $this->belongsTo(MailAddress::class, 'recipient_mail_address_id');
    }

    /**
     * The internal user who approved the answers, if any.
     *
     * @return BelongsTo<User, $this>
     */
    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    /**
     * The run queued for the sending agent when the answers were approved.
     *
     * @return BelongsTo<PromptRun, $this>
     */
    public function promptRun(): BelongsTo
    {
        return $this->belongsTo(PromptRun::class);
    }

    /**
     * The questions of this questionnaire, in display order.
     *
     * @return HasMany<QuestionnaireQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(QuestionnaireQuestion::class)->orderBy('position');
    }

    /**
     * The project the questionnaire belongs to, through its context (null once the
     * context's project has been deleted).
     */
    public function project(): ?Project
    {
        return $this->agentContext?->project;
    }

    /**
     * The agent that created and sent the questionnaire, through its context.
     */
    public function sendingAgent(): ?Agent
    {
        return $this->agentContext?->agent;
    }

    /**
     * The task the questionnaire belongs to, when its context works one.
     */
    public function task(): ?Task
    {
        return $this->agentContext?->task;
    }

    /**
     * The recipient's e-mail address.
     */
    public function recipientEmail(): ?string
    {
        return $this->recipientMailAddress?->mail;
    }

    /**
     * The absolute fill-in link, always built against the configured APP_URL
     * rather than the current request host. Questionnaires are created and sent
     * from agent (MCP) runs whose request arrives on the internal sandbox host
     * (host.docker.internal); letting {@see route()} inherit that host would email
     * recipients a link their browser cannot resolve. Pinning it to app.url keeps
     * the link reachable from a human's browser.
     */
    public function fillUrl(): string
    {
        return rtrim((string) config('app.url'), '/').route('questionnaire.fill', $this->token, false);
    }

    /**
     * The recipient as a known user, when a user exists with that e-mail address
     * (who must then log in to fill the form in). Resolved once and memoized.
     */
    public function recipientUser(): ?User
    {
        if (! $this->recipientUserResolved) {
            $email = $this->recipientEmail();

            $this->recipientUser = $email === null
                ? null
                : User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->first();

            $this->recipientUserResolved = true;
        }

        return $this->recipientUser;
    }

    /**
     * Whether filling the form in requires login — i.e. the recipient is a known user.
     */
    public function requiresLogin(): bool
    {
        return $this->recipientUser() !== null;
    }

    /**
     * Display-ready shape for the frontend and MCP responses. The questions
     * relation should be eager loaded; answers are only meaningful once set.
     *
     * @return array<string, mixed>
     */
    public function toDisplayArray(): array
    {
        return [
            'id' => $this->id,
            'project' => $this->project()?->name,
            'title' => $this->title,
            'description' => $this->description,
            'recipient_email' => $this->recipientEmail(),
            'requires_login' => $this->requiresLogin(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'prompt_run_id' => $this->prompt_run_id,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'answered_at' => $this->answered_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'questions' => $this->questions
                ->map(fn (QuestionnaireQuestion $question): array => $question->toDisplayArray())
                ->all(),
        ];
    }
}
