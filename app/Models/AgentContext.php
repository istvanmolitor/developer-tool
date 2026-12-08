<?php

namespace App\Models;

use Database\Factories\AgentContextFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A `claude -p` conversation: the project it runs in, the agent it runs as and
 * the user who talks to it. Its runs continue the same claude session.
 *
 * A context bound to a task is that task's own conversation: the work the system
 * hands the agent runs apart from the chats the user has with the same agent.
 */
class AgentContext extends Model
{
    /** @use HasFactory<AgentContextFactory> */
    use HasFactory;

    /**
     * A context only gets its session id filled in once; there is no
     * "updated_at" column, so disable Eloquent's maintenance of it.
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'project_id',
        'agent_id',
        'task_id',
        'user_id',
        'session_id',
    ];

    /**
     * Start a new context — a fresh claude session — for the given project, agent and user.
     */
    public static function start(Project $project, ?Agent $agent = null, ?User $user = null): self
    {
        return self::create([
            'project_id' => $project->id,
            'agent_id' => $agent?->id,
            'user_id' => $user?->id,
        ]);
    }

    /**
     * Start a new context for a task: the agent works on it in a claude session of
     * its own, separate from the chats the user has with that agent.
     */
    public static function startForTask(Task $task, Agent $agent, ?User $user = null): self
    {
        return self::create([
            'project_id' => $task->project_id,
            'agent_id' => $agent->id,
            'task_id' => $task->id,
            'user_id' => $user?->id,
        ]);
    }

    /**
     * The context a run of the given task continues: the task's latest conversation
     * with this agent, or a new one when the task was never handed to it. Handing the
     * task on to another agent therefore starts that agent off with a clean session.
     */
    public static function forTask(Task $task, Agent $agent, ?User $user = null): self
    {
        return self::query()
            ->where('task_id', $task->id)
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->first()
            ?? self::startForTask($task, $agent, $user);
    }

    /**
     * The context a chat of the given project, agent and user continues: their latest
     * context, or a new one when they have none yet. Task contexts are left out: a
     * chat never continues a task's conversation.
     */
    public static function current(Project $project, ?Agent $agent, User $user): self
    {
        return self::query()
            ->whereNull('task_id')
            ->where('project_id', $project->id)
            ->where('agent_id', $agent?->id)
            ->where('user_id', $user->id)
            ->latest('id')
            ->first()
            ?? self::start($project, $agent, $user);
    }

    /**
     * Start a new context for the given user with this context's project and agent,
     * so the chat goes on in a fresh claude session. The new one is a chat context:
     * it stays unbound to a task even when started from a task's conversation.
     */
    public function startNew(User $user): self
    {
        return self::create([
            'project_id' => $this->project_id,
            'agent_id' => $this->agent_id,
            'user_id' => $user->id,
        ]);
    }

    /**
     * The project the context's runs execute in.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The agent the context's runs execute as, if any.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * The task the context works on, when it is a task's conversation and not a chat.
     *
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * The user who started the context, if known.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The prompts run in this context.
     *
     * @return HasMany<PromptRun, $this>
     */
    public function promptRuns(): HasMany
    {
        return $this->hasMany(PromptRun::class);
    }

    /**
     * Questionnaires an agent created in this context to collect answers.
     *
     * @return HasMany<Questionnaire, $this>
     */
    public function questionnaires(): HasMany
    {
        return $this->hasMany(Questionnaire::class)->latest('id');
    }
}
