<?php

namespace App\Models;

use App\Enums\McpToolCallStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single MCP tool invocation: which tool of which server was called, with what
 * arguments, what it returned (or the error it raised), how long it took, and —
 * when the call was made inside a prompt run — which run. The acting agent and
 * project are not stored: they are derived from the run's context through
 * {@see promptRun()}.
 *
 * @property McpToolCallStatus $status
 */
class McpToolCall extends Model
{
    /**
     * A call is written once when it finishes; there is no "updated_at" column,
     * so disable Eloquent's maintenance of it.
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'prompt_run_id',
        'server',
        'tool',
        'arguments',
        'status',
        'result',
        'error_message',
        'duration_ms',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => McpToolCallStatus::class,
            'arguments' => 'array',
            'duration_ms' => 'integer',
        ];
    }

    /**
     * The prompt run the call was made in, if any. The acting agent and project
     * are reached through it ({@see PromptRun::agent()}, {@see PromptRun::project()}).
     *
     * @return BelongsTo<PromptRun, $this>
     */
    public function promptRun(): BelongsTo
    {
        return $this->belongsTo(PromptRun::class);
    }
}
