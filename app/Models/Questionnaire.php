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

/**
 * A questionnaire an agent sends to a recipient to collect structured answers it
 * needs before it can carry on. The recipient fills it in and submits the
 * answers (which do nothing on their own); once an internal user approves them,
 * the sending agent is handed the answers in a new run.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $created_by_agent_id
 * @property int|null $recipient_user_id
 * @property string $recipient_email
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
 * @property-read Project $project
 * @property-read Agent|null $createdByAgent
 * @property-read User|null $recipientUser
 * @property-read User|null $approvedByUser
 * @property-read PromptRun|null $promptRun
 * @property-read Collection<int, QuestionnaireQuestion> $questions
 */
class Questionnaire extends Model
{
    /** @use HasFactory<QuestionnaireFactory> */
    use HasFactory;

    protected $fillable = [
        'created_by_agent_id',
        'recipient_user_id',
        'recipient_email',
        'title',
        'description',
    ];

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
     * The project this questionnaire belongs to.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The agent that created and sent the questionnaire, if any.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function createdByAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'created_by_agent_id');
    }

    /**
     * The recipient when it is a known user (who must log in to fill it in).
     *
     * @return BelongsTo<User, $this>
     */
    public function recipientUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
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
     * Display-ready shape for the frontend and MCP responses. The questions
     * relation should be eager loaded; answers are only meaningful once set.
     *
     * @return array<string, mixed>
     */
    public function toDisplayArray(): array
    {
        return [
            'id' => $this->id,
            'project' => $this->project->name ?? null,
            'title' => $this->title,
            'description' => $this->description,
            'recipient_email' => $this->recipient_email,
            'requires_login' => $this->recipient_user_id !== null,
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
