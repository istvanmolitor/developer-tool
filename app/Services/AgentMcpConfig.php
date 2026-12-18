<?php

namespace App\Services;

use App\Http\Middleware\AuthenticateRunToken;
use App\Mcp\Servers\MailServer;
use App\Mcp\Servers\MessageServer;
use App\Mcp\Servers\QuestionnaireServer;
use App\Mcp\Servers\TaskServer;
use App\Models\Agent;
use App\Models\PromptRun;
use App\Services\Mcp\RunToken;

/**
 * Works out which of this application's MCP servers an agent run gets — the
 * `--mcp-config` payload — and which MCP tools it gets on top of its own tools
 * list.
 *
 * Runs happen inside the project's own directory, which has no `.mcp.json`
 * pointing back here, so every server is started through this application's
 * artisan by absolute path. A server bound to a run carries the run's id in its
 * environment, so whatever the agent does through it is attributed to the run.
 *
 * @see ClaudePromptRunner::command()
 */
final class AgentMcpConfig
{
    /**
     * The `mail` MCP server's reply tool as Claude Code names it.
     */
    public const REPLY_EMAIL_TOOL = 'mcp__mail__reply-email';

    /**
     * The `mail` MCP server's send tool as Claude Code names it.
     */
    public const SEND_EMAIL_TOOL = 'mcp__mail__send-email';

    /**
     * The `mail` MCP server's search tool as Claude Code names it.
     */
    public const SEARCH_MAIL_TOOL = 'mcp__mail__search-mail';

    /**
     * The servers a run can get, each given only to an agent whose tools opt into
     * it (an `mcp__<server>__*` entry) — the same rule for every server, so the
     * agent's tools list alone decides what it may reach.
     *
     * @var list<string>
     */
    private const OPT_IN_SERVERS = ['tasks', 'schedules', 'agents', 'messages', 'docs', 'attachments', 'questionnaires', 'projects', 'stacks'];

    /**
     * The servers that read the run's id for their own behaviour — task and
     * message attribution, and scoping a search to the run's project. They get
     * the id under the variable they read ({@see MailServer::PROMPT_RUN_ENV}); the
     * `mail` server is the same kind of run-bound server (see {@see serverEnv()}).
     *
     * This is NOT the same as which servers get the id for *logging*: every server
     * gets that, under {@see McpToolCallLogger::PROMPT_RUN_ENV}, so a call to any
     * tool is attributed to the run — without changing these servers' behaviour.
     *
     * @var array<string, string>
     */
    private const RUN_BOUND_SERVERS = [
        'tasks' => TaskServer::PROMPT_RUN_ENV,
        'messages' => MessageServer::PROMPT_RUN_ENV,
        'questionnaires' => QuestionnaireServer::PROMPT_RUN_ENV,
    ];

    /**
     * Whether the agent has a mailbox of its own, once resolved.
     */
    private ?bool $hasMailbox = null;

    public function __construct(
        private readonly Agent $agent,
        private readonly ?PromptRun $run = null,
    ) {}

    /**
     * The `mcpServers` map for `--mcp-config`, empty when the agent gets none.
     *
     * Every server is opt-in: the agent's tools list has to carry an
     * `mcp__<server>__*` entry for it (see {@see OPT_IN_SERVERS}). The `tasks`,
     * `messages` and `questionnaires` servers are additionally bound to the run, so
     * the task changes, the messages and the questionnaires the agent makes are
     * attributed to it. The one server the tools list does not decide is `mail`:
     * the agent's mailboxes do. An agent a mailbox is assigned to gets it (bound to
     * the run), because that assignment is what says it answers that mailbox's mail
     * — see {@see hasMailbox()}.
     *
     * The shape depends on the transport: stdio servers carry `command`/`args`/`env`,
     * HTTP servers carry `type`/`url`/`headers` (see {@see httpServers()}).
     *
     * @return array<string, array<string, mixed>>
     */
    public function servers(): array
    {
        $handles = [];

        foreach (self::OPT_IN_SERVERS as $server) {
            if ($this->usesServer($server)) {
                $handles[] = $server;
            }
        }

        if ($this->hasMailbox()) {
            $handles[] = 'mail';
        }

        if ($handles === []) {
            return [];
        }

        if ($this->usesHttpTransport()) {
            return $this->httpServers($handles);
        }

        $servers = [];

        foreach ($handles as $server) {
            $servers[$server] = $this->server($server, $this->serverEnv($server));
        }

        return $servers;
    }

    /**
     * Whether this run reaches the MCP servers over HTTP instead of stdio: the
     * sandbox is on and an endpoint is configured, and there is a run to issue a
     * token for. In the sandbox the `claude` sidecar has no php/artisan to start
     * a stdio server, so it calls the control-plane's web endpoints with a signed
     * run token instead (plan.md II./10).
     */
    private function usesHttpTransport(): bool
    {
        return $this->run !== null
            && (bool) config('developer-tool.sandbox.enabled')
            && filled(config('developer-tool.sandbox.mcp_base_url'));
    }

    /**
     * HTTP server definitions for `--mcp-config`: every granted server points at
     * `<mcp_base_url>/mcp/<handle>` and carries one run token, scoped to exactly
     * these handles, in its Authorization header. The control-plane authenticates
     * and attributes each call from the token ({@see AuthenticateRunToken}).
     *
     * @param  list<string>  $handles
     * @return array<string, array{type: string, url: string, headers: array<string, string>}>
     */
    private function httpServers(array $handles): array
    {
        $baseUrl = rtrim((string) config('developer-tool.sandbox.mcp_base_url'), '/');
        $token = $this->issueRunToken($handles);

        $servers = [];

        foreach ($handles as $server) {
            $servers[$server] = [
                'type' => 'http',
                'url' => $baseUrl.'/mcp/'.$server,
                'headers' => ['Authorization' => 'Bearer '.$token],
            ];
        }

        return $servers;
    }

    /**
     * Mint the run token for an HTTP run, scoped to the granted servers. The
     * project and agent come from the run's context when loaded; the servers
     * themselves re-derive them from the run id, so they are carried for future
     * use, not required by the current tools.
     *
     * @param  list<string>  $handles
     */
    private function issueRunToken(array $handles): string
    {
        $this->run?->loadMissing('agentContext');
        $context = $this->run?->agentContext;

        return app(RunToken::class)->issue(
            promptRunId: (int) $this->run?->id,
            projectId: $context?->project_id,
            agentId: $context?->agent_id,
            servers: $handles,
            issuedAt: (int) now()->timestamp,
        );
    }

    /**
     * The environment a server is started with, or null when there is no run.
     *
     * Every server carries the run's id under the logging variable, so every tool
     * call it serves can be attributed to the run. The run-bound servers (tasks,
     * messages, mail) additionally carry it under the variable they read for their
     * own attribution and search scoping — see {@see RUN_BOUND_SERVERS}.
     *
     * @return array<string, string>|null
     */
    private function serverEnv(string $server): ?array
    {
        if ($this->run === null) {
            return null;
        }

        $id = (string) $this->run->id;

        $env = [McpToolCallLogger::PROMPT_RUN_ENV => $id];

        if ($this->isRunBound($server)) {
            $env[MailServer::PROMPT_RUN_ENV] = $id;
        }

        return $env;
    }

    /**
     * Whether the server reads the run's id for its own behaviour (attribution,
     * search scoping): the tasks, messages and questionnaires servers, and the mail
     * server.
     */
    private function isRunBound(string $server): bool
    {
        return $server === 'mail' || array_key_exists($server, self::RUN_BOUND_SERVERS);
    }

    /**
     * The MCP tools an agent restricted to a tools list gets beyond that list: the
     * reply, send and search tools, when a mailbox is assigned to the agent, so it
     * can answer that mailbox's mail, send new mail from it and look up what was
     * written in it before. Everything else an agent may reach comes from its own
     * tools list.
     *
     * @return list<string>
     */
    public function sharedTools(): array
    {
        return $this->hasMailbox()
            ? [self::REPLY_EMAIL_TOOL, self::SEND_EMAIL_TOOL, self::SEARCH_MAIL_TOOL]
            : [];
    }

    /**
     * Whether a mailbox is assigned to this agent, and the run it could answer
     * that mailbox's mail in exists.
     *
     * Outgoing mail follows the mailbox assignment, not the agent's tools list:
     * the mailbox names the agent that handles its messages, so that assignment
     * is what grants the `mail` server and the reply tool. The reply itself stays
     * scoped to the message the run was handed — the tool only answers the
     * incoming e-mail bound to the run, once.
     */
    private function hasMailbox(): bool
    {
        return $this->hasMailbox ??= $this->run !== null && $this->agent->mailboxes()->exists();
    }

    /**
     * Whether the agent is allowed any tool of the named local MCP server, i.e.
     * its tools list carries an `mcp__<server>__*` entry. An agent with no tools
     * list is restricted to nothing — it inherits every tool — so it gets every
     * server.
     */
    private function usesServer(string $server): bool
    {
        $tools = AgentToolService::normalize($this->agent->tools);

        if ($tools === null) {
            return true;
        }

        $prefix = "mcp__{$server}__";

        foreach ($tools as $tool) {
            if (str_starts_with($tool, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A local MCP server definition for `--mcp-config`, optionally bound to a run
     * through its environment.
     *
     * @param  array<string, string>|null  $env
     * @return array{command: string, args: list<string>, env?: array<string, string>}
     */
    private function server(string $server, ?array $env = null): array
    {
        return array_filter([
            'command' => 'php',
            'args' => [base_path('artisan'), 'mcp:start', $server],
            'env' => $env,
        ], fn ($value): bool => $value !== null);
    }
}
