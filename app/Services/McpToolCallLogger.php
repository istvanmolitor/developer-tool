<?php

namespace App\Services;

use App\Enums\McpToolCallStatus;
use App\Mcp\Servers\MailServer;
use App\Mcp\Servers\TaskServer;
use App\Mcp\Tools\LoggedTool;
use App\Repositories\Contracts\McpToolCallRepository;
use App\Repositories\Contracts\PromptRunRepository;

/**
 * Writes a row for every MCP tool call. The run it belongs to is resolved from
 * the id the prompt run puts in the server's environment — the same source the
 * task server reads ({@see TaskServer}). A call made outside any run (Claude Code
 * via .mcp.json, or a server not bound to the run) has no such id and is logged
 * with a null run; the acting agent and project are then simply unknown, as they
 * are only ever derived from the run.
 *
 * The call is logged through {@see LoggedTool}, which guards every invocation
 * here so a logging failure can never break the tool call itself.
 */
class McpToolCallLogger
{
    /**
     * Environment variable carrying the run's id for logging, set on *every*
     * server a run starts (not only the run-bound ones), so a call to any tool
     * can be attributed to the run. It is deliberately separate from
     * {@see MailServer::PROMPT_RUN_ENV}: that one additionally drives task/message
     * attribution and search scoping, so it stays only on the servers that read
     * it — adding it everywhere would change their behaviour.
     */
    public const PROMPT_RUN_ENV = 'DEVELOPER_TOOL_LOG_PROMPT_RUN_ID';

    public function __construct(
        private McpToolCallRepository $calls,
        private PromptRunRepository $promptRuns,
    ) {}

    /**
     * Record one finished tool call.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function log(
        string $server,
        string $tool,
        array $arguments,
        ?string $result,
        McpToolCallStatus $status,
        ?string $errorMessage,
        int $durationMs,
    ): void {
        $this->calls->create([
            'prompt_run_id' => $this->resolvePromptRunId(),
            'server' => $server,
            'tool' => $tool,
            'arguments' => $arguments,
            'status' => $status,
            'result' => $result,
            'error_message' => $errorMessage,
            'duration_ms' => $durationMs,
        ]);
    }

    /**
     * The id of the prompt run the current MCP server was started for, or null
     * when the call is made outside a run (or the run no longer exists). Reads the
     * logging variable set on every run server, falling back to the run-binding
     * one. The existence check keeps a stale id from breaking the foreign key.
     */
    private function resolvePromptRunId(): ?int
    {
        $promptRunId = (int) getenv(self::PROMPT_RUN_ENV);

        if ($promptRunId <= 0) {
            $promptRunId = (int) getenv(MailServer::PROMPT_RUN_ENV);
        }

        if ($promptRunId <= 0) {
            return null;
        }

        return $this->promptRuns->find($promptRunId)?->id;
    }
}
