<?php

namespace App\Services\Mcp;

use App\Mcp\Tools\LoggedTool;
use App\Services\AgentMcpConfig;
use App\Services\McpToolCallLogger;

/**
 * The prompt run the current MCP tool call belongs to, resolved once per
 * request/process behind a single seam so the servers no longer read the
 * environment directly.
 *
 * Two transports feed it:
 *
 *  - **stdio** — a `php artisan mcp:start <server>` process started by
 *    {@see AgentMcpConfig} with the run's id in its environment.
 *    This is the current behaviour and the fallback here: no token is bound, so
 *    {@see promptRunId()} reads the same variables the servers used to read, and
 *    {@see server()} reads the handle from the process argv.
 *
 *  - **HTTP** — the project sandbox calls the control-plane's web MCP endpoint
 *    with a signed, expiring run token. {@see AuthenticateRunToken} verifies the
 *    token, checks the requested server is in its scope, and binds it here. The
 *    bound token then answers both {@see promptRunId()} and {@see server()},
 *    because a single web process serves every run and the environment carries
 *    nothing run-specific.
 *
 * Registered as a scoped singleton (see AppServiceProvider), so each request —
 * or each stdio process — gets its own instance.
 */
class RunContext
{
    private ?RunTokenPayload $token = null;

    private ?string $server = null;

    /**
     * Bind the authenticated run token of the current HTTP request, and the MCP
     * server it is addressing, so every read below answers from the token
     * instead of the environment.
     */
    public function bind(RunTokenPayload $token, string $server): void
    {
        $this->token = $token;
        $this->server = $server;
    }

    /**
     * The id of the prompt run the current call is BOUND to — for the servers
     * that scope their behaviour to the run (task/message/questionnaire/mail
     * attribution and search scoping) — or null when the call is made outside
     * any run.
     *
     * HTTP: the bound token's run id. stdio: the run-binding variable, exactly
     * what those servers read inline before (NOT the logging variable), so a
     * server that was not run-bound stays unbound.
     */
    public function promptRunId(): ?int
    {
        if ($this->token !== null) {
            return $this->token->promptRunId;
        }

        $id = (int) getenv(RunTokenPayload::STDIO_ENV);

        return $id > 0 ? $id : null;
    }

    /**
     * The id of the prompt run the current call is attributed to for LOGGING,
     * or null outside any run.
     *
     * HTTP: the bound token's run id. stdio: the logging variable set on every
     * run server, falling back to the run-binding one — exactly what
     * {@see McpToolCallLogger} resolved inline before.
     */
    public function loggingRunId(): ?int
    {
        if ($this->token !== null) {
            return $this->token->promptRunId;
        }

        $id = (int) getenv(McpToolCallLogger::PROMPT_RUN_ENV);

        if ($id <= 0) {
            $id = (int) getenv(RunTokenPayload::STDIO_ENV);
        }

        return $id > 0 ? $id : null;
    }

    /**
     * The handle of the MCP server serving the current call (e.g. `tasks`), or
     * `unknown` when it cannot be determined.
     *
     * HTTP: the server the token was bound for. stdio: read from the running
     * `php artisan mcp:start <handle>` argv — the resolution {@see LoggedTool}
     * did inline before.
     */
    public function server(): string
    {
        if ($this->server !== null) {
            return $this->server;
        }

        $argv = $_SERVER['argv'] ?? [];

        if (is_array($argv)) {
            foreach ($argv as $index => $argument) {
                if ($argument === 'mcp:start') {
                    return (string) ($argv[$index + 1] ?? 'unknown');
                }
            }
        }

        return 'unknown';
    }

    /**
     * The bound run token of the current HTTP request, if any — the project and
     * agent the run acts for, for servers that scope their behaviour to them.
     */
    public function token(): ?RunTokenPayload
    {
        return $this->token;
    }
}
