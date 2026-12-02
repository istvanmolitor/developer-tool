<?php

namespace App\Models;

use Database\Factories\ScheduledTaskFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int|null $project_id
 * @property-read Project|null $project
 * @property int|null $agent_id
 * @property-read Agent|null $agent
 * @property string $name
 * @property string $prompt
 * @property string $cron_expression
 * @property bool $is_active
 * @property Carbon|null $last_run_at
 */
class ScheduledTask extends Model
{
    /** @use HasFactory<ScheduledTaskFactory> */
    use HasFactory;

    protected $fillable = [
        'project_id',
        'agent_id',
        'name',
        'prompt',
        'cron_expression',
        'is_active',
        'last_run_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    /**
     * The project the scheduled prompt runs against.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The agent that runs the scheduled prompt.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * The log of this task's firings — each the prompt run it queued, and when.
     *
     * @return HasMany<ScheduledTaskRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(ScheduledTaskRun::class);
    }
}
