<?php

namespace App\Models;

use App\Enums\TaskLinkType;
use Carbon\CarbonImmutable;
use Database\Factories\TaskLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A directed relationship between two tasks: source → (type) → target.
 *
 * @property int $id
 * @property int $source_task_id
 * @property int $target_task_id
 * @property TaskLinkType $type
 * @property int|null $created_by_user_id
 * @property int|null $created_by_agent_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Task $source
 * @property-read Task $target
 * @property-read User|null $createdByUser
 * @property-read Agent|null $createdByAgent
 */
class TaskLink extends Model
{
    /** @use HasFactory<TaskLinkFactory> */
    use HasFactory;

    protected $fillable = [
        'source_task_id',
        'target_task_id',
        'type',
        'created_by_user_id',
        'created_by_agent_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TaskLinkType::class,
        ];
    }

    /**
     * The task the link points from.
     *
     * @return BelongsTo<Task, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'source_task_id');
    }

    /**
     * The task the link points to.
     *
     * @return BelongsTo<Task, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'target_task_id');
    }

    /**
     * The user who created the link from the web UI, if any.
     *
     * @return BelongsTo<User, $this>
     */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * The agent who created the link through the tasks MCP, if any.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function createdByAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'created_by_agent_id');
    }
}
