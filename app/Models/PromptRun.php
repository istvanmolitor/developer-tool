<?php

namespace App\Models;

use App\Enums\PromptRunStatus;
use App\Enums\SearchType;
use App\Services\Search\IndexedInSearch;
use App\Services\Search\Searchable;
use Database\Factories\PromptRunFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Str;

/**
 * @property PromptRunStatus $status
 */
class PromptRun extends Model implements Searchable
{
    /** @use HasFactory<PromptRunFactory> */
    use HasFactory;

    use IndexedInSearch;

    /**
     * A run is created once and streamed onto in place; there is no
     * "updated_at" column, so disable Eloquent's maintenance of it.
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'agent_context_id',
        'prompt',
        'status',
        'exit_code',
        'output',
        'error_output',
        'cost_usd',
        'started_at',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PromptRunStatus::class,
            'exit_code' => 'integer',
            'cost_usd' => 'decimal:6',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * The context (project, agent, user and claude session) this prompt was run in.
     *
     * @return BelongsTo<AgentContext, $this>
     */
    public function agentContext(): BelongsTo
    {
        return $this->belongsTo(AgentContext::class);
    }

    /**
     * The project this prompt was run against, through its context.
     *
     * @return HasOneThrough<Project, AgentContext, $this>
     */
    public function project(): HasOneThrough
    {
        return $this->hasOneThrough(Project::class, AgentContext::class, 'id', 'id', 'agent_context_id', 'project_id');
    }

    /**
     * The agent this prompt was run as, if any, through its context.
     *
     * @return HasOneThrough<Agent, AgentContext, $this>
     */
    public function agent(): HasOneThrough
    {
        return $this->hasOneThrough(Agent::class, AgentContext::class, 'id', 'id', 'agent_context_id', 'agent_id');
    }

    /**
     * The task this prompt works on, when its context is a task's conversation
     * and not a chat, through its context.
     *
     * @return HasOneThrough<Task, AgentContext, $this>
     */
    public function task(): HasOneThrough
    {
        return $this->hasOneThrough(Task::class, AgentContext::class, 'id', 'id', 'agent_context_id', 'task_id');
    }

    /**
     * The user who started this run, if known, through its context.
     *
     * @return HasOneThrough<User, AgentContext, $this>
     */
    public function user(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, AgentContext::class, 'id', 'id', 'agent_context_id', 'user_id');
    }

    /**
     * The incoming message this run was started to handle, if any.
     *
     * @return HasOne<IncomingEmail, $this>
     */
    public function incomingEmail(): HasOne
    {
        return $this->hasOne(IncomingEmail::class);
    }

    /**
     * @return Builder<static>
     */
    public static function searchableQuery(): Builder
    {
        return static::query()->with('agentContext');
    }

    public static function searchType(): SearchType
    {
        return SearchType::Prompt;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSearchDocument(): array
    {
        return [
            'title' => Str::limit(Str::squish($this->prompt), 150),
            'body' => $this->prompt,
            // The output can be huge; its beginning is plenty to find a run by.
            'extra' => Str::limit((string) $this->output, 20000, ''),
            'project_id' => $this->agentContext?->project_id,
            'agent_ids' => $this->agentContext?->agent_id === null ? [] : [$this->agentContext->agent_id],
            'status' => $this->status->value,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
