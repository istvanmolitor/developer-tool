<?php

namespace App\Services\Mcp;

use App\Mcp\Servers\MailServer;
use App\Services\AgentMcpConfig;

/**
 * What a run token carries: which prompt run (and its project and agent) the
 * sandbox is acting for, which MCP servers it may reach, and when the token
 * stops being valid.
 *
 * The scope (the server list) is the HTTP mirror of the stdio rule in
 * {@see AgentMcpConfig}: there, a run only gets the servers its
 * agent's tools opt into, by starting only those processes; here the same set
 * is baked into the token, and {@see AuthenticateRunToken} rejects a call to
 * any server not in it.
 */
final class RunTokenPayload
{
    /**
     * The environment variable the stdio transport carries the run's id in for
     * run binding — the variable the run-bound servers read when no token is
     * present. Kept equal to {@see MailServer::PROMPT_RUN_ENV}
     * so the two transports agree.
     */
    public const STDIO_ENV = 'DEVELOPER_TOOL_PROMPT_RUN_ID';

    /**
     * @param  list<string>  $servers  Handles of the MCP servers this token may reach.
     * @param  int  $expiresAt  Unix timestamp after which the token is invalid.
     */
    public function __construct(
        public readonly int $promptRunId,
        public readonly ?int $projectId,
        public readonly ?int $agentId,
        public readonly array $servers,
        public readonly int $expiresAt,
    ) {}

    /**
     * Whether this token grants access to the named MCP server.
     */
    public function allows(string $server): bool
    {
        return in_array($server, $this->servers, true);
    }

    /**
     * Whether the token's lifetime has elapsed by the given moment.
     */
    public function isExpired(int $now): bool
    {
        return $now >= $this->expiresAt;
    }

    /**
     * @return array{run: int, project: ?int, agent: ?int, servers: list<string>, exp: int}
     */
    public function toArray(): array
    {
        return [
            'run' => $this->promptRunId,
            'project' => $this->projectId,
            'agent' => $this->agentId,
            'servers' => $this->servers,
            'exp' => $this->expiresAt,
        ];
    }

    /**
     * Rebuild a payload from its stored array, or null when the shape is wrong
     * (a tampered or truncated token).
     *
     * @param  mixed  $data
     */
    public static function fromArray($data): ?self
    {
        if (! is_array($data)) {
            return null;
        }

        $run = $data['run'] ?? null;
        $servers = $data['servers'] ?? null;
        $exp = $data['exp'] ?? null;

        if (! is_int($run) || $run <= 0 || ! is_array($servers) || ! is_int($exp)) {
            return null;
        }

        $project = $data['project'] ?? null;
        $agent = $data['agent'] ?? null;

        return new self(
            promptRunId: $run,
            projectId: is_int($project) ? $project : null,
            agentId: is_int($agent) ? $agent : null,
            servers: array_values(array_filter($servers, 'is_string')),
            expiresAt: $exp,
        );
    }
}
