<?php

namespace App\Models;

use App\Enums\SearchType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Observers\TaskObserver;
use App\Services\Search\IndexedInSearch;
use App\Services\Search\Searchable;
use Carbon\CarbonImmutable;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property int $id
 * @property int $project_id
 * @property int|null $agent_id
 * @property int|null $sprint_id
 * @property int|null $held_by_agent_id
 * @property int|null $created_by_user_id
 * @property int|null $created_by_agent_id
 * @property string $title
 * @property TaskType $type
 * @property string|null $description
 * @property TaskStatus $status
 * @property bool $auto_run
 * @property TaskPriority $priority
 * @property CarbonImmutable|null $due_date
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Project $project
 * @property-read Agent|null $agent
 * @property-read Sprint|null $sprint
 * @property-read Agent|null $heldBy
 * @property-read User|null $createdByUser
 * @property-read Agent|null $createdByAgent
 * @property-read array{type: 'user'|'agent'|null, name: string|null, avatar_url: string|null} $creator
 * @property-read Collection<int, AgentContext> $agentContexts
 * @property-read Collection<int, TaskChange> $taskChanges
 * @property-read Collection<int, TaskComment> $comments
 * @property-read Collection<int, TaskLink> $outgoingLinks
 * @property-read Collection<int, TaskLink> $incomingLinks
 */
#[ObservedBy(TaskObserver::class)]
class Task extends Model implements Searchable
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    use IndexedInSearch;

    protected $fillable = [
        'agent_id',
        'sprint_id',
        'held_by_agent_id',
        'title',
        'type',
        'description',
        'status',
        'auto_run',
        'priority',
        'due_date',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'auto_run' => 'boolean',
            'priority' => TaskPriority::class,
            'type' => TaskType::class,
            'due_date' => 'date',
        ];
    }

    /**
     * The project this task belongs to.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The agent assigned to this task, if any.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * The sprint this task is assigned to, if any.
     *
     * @return BelongsTo<Sprint, $this>
     */
    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    /**
     * The agent currently holding (actively working) the task, if any. Set
     * while a run is dispatched for it, cleared when the run finishes.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function heldBy(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'held_by_agent_id');
    }

    /**
     * The user who created the task from the web UI, if any.
     *
     * @return BelongsTo<User, $this>
     */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * The agent who created the task through the tasks MCP, if any.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function createdByAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'created_by_agent_id');
    }

    /**
     * Display-ready creator: a user, an agent, or neither (legacy rows).
     * The createdByUser and createdByAgent relations should be eager loaded.
     *
     * @return Attribute<array{type: 'user'|'agent'|null, name: string|null, avatar_url: string|null}, never>
     */
    protected function creator(): Attribute
    {
        return Attribute::get(fn (): array => match (true) {
            $this->created_by_user_id !== null => [
                'type' => 'user',
                'name' => $this->createdByUser?->name,
                'avatar_url' => $this->createdByUser?->avatar_url,
            ],
            $this->created_by_agent_id !== null => [
                'type' => 'agent',
                'name' => $this->createdByAgent?->name,
                'avatar_url' => $this->createdByAgent?->avatar_url,
            ],
            default => ['type' => null, 'name' => null, 'avatar_url' => null],
        });
    }

    /**
     * The conversations the task's agents work on it in — one claude session per
     * agent the task was handed to, kept apart from the users' chats.
     *
     * @return HasMany<AgentContext, $this>
     */
    public function agentContexts(): HasMany
    {
        return $this->hasMany(AgentContext::class);
    }

    /**
     * Questionnaires an agent raised while working this task, reached through the
     * task's agent contexts — the questions asked about this task, and their answers.
     *
     * @return HasManyThrough<Questionnaire, AgentContext, $this>
     */
    public function questionnaires(): HasManyThrough
    {
        return $this->hasManyThrough(Questionnaire::class, AgentContext::class, 'task_id', 'agent_context_id', 'id', 'id');
    }

    /**
     * The task's change log (status, priority, type, assignee, due date), oldest first.
     *
     * @return HasMany<TaskChange, $this>
     */
    public function taskChanges(): HasMany
    {
        return $this->hasMany(TaskChange::class)->oldest('id');
    }

    /**
     * Comments under the task written by users or agents, oldest first.
     *
     * @return HasMany<TaskComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->oldest('id');
    }

    /**
     * Hand-off messages addressed on this task (agent → agent), oldest first.
     * Shown on the task timeline alongside comments, visually distinct.
     *
     * @return HasMany<AgentMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AgentMessage::class)->oldest('id');
    }

    /**
     * Files attached to this task, so an agent can reference them.
     *
     * @return BelongsToMany<Attachment, $this>
     */
    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(Attachment::class)->withTimestamps();
    }

    /**
     * Links where this task is the source (the outward view: this task
     * blocks / depends on / relates to the target).
     *
     * @return HasMany<TaskLink, $this>
     */
    public function outgoingLinks(): HasMany
    {
        return $this->hasMany(TaskLink::class, 'source_task_id');
    }

    /**
     * Links where this task is the target (the inward view: another task
     * blocks / depends on / relates to this one).
     *
     * @return HasMany<TaskLink, $this>
     */
    public function incomingLinks(): HasMany
    {
        return $this->hasMany(TaskLink::class, 'target_task_id');
    }

    public static function searchType(): SearchType
    {
        return SearchType::Task;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSearchDocument(): array
    {
        return [
            'title' => $this->title,
            'body' => $this->description,
            'project_id' => $this->project_id,
            'agent_ids' => $this->agent_id === null ? [] : [$this->agent_id],
            'status' => $this->status->value,
            'priority' => $this->priority->value,
            'priority_rank' => match ($this->priority) {
                TaskPriority::High => 0,
                TaskPriority::Medium => 1,
                default => 2,
            },
            'task_type' => $this->type->value,
            'position' => $this->position,
            'due_date' => $this->due_date?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
