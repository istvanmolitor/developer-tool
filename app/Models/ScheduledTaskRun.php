<?php

namespace App\Models;

use Database\Factories\ScheduledTaskRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A log row written each time a scheduled task fires: which task, which prompt
 * run it queued, and when.
 *
 * @property int $scheduled_task_id
 * @property-read ScheduledTask $scheduledTask
 * @property int $prompt_run_id
 * @property-read PromptRun $promptRun
 * @property Carbon|null $created_at
 */
class ScheduledTaskRun extends Model
{
    /** @use HasFactory<ScheduledTaskRunFactory> */
    use HasFactory;

    /**
     * A log row is written once and never updated.
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'scheduled_task_id',
        'prompt_run_id',
    ];

    /**
     * The scheduled task this run came from.
     *
     * @return BelongsTo<ScheduledTask, $this>
     */
    public function scheduledTask(): BelongsTo
    {
        return $this->belongsTo(ScheduledTask::class);
    }

    /**
     * The prompt run this occurrence queued.
     *
     * @return BelongsTo<PromptRun, $this>
     */
    public function promptRun(): BelongsTo
    {
        return $this->belongsTo(PromptRun::class);
    }
}
