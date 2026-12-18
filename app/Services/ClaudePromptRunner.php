<?php

namespace App\Services;

use App\Enums\PromptRunStatus;
use App\Jobs\RunClaudePrompt;
use App\Models\Agent;
use App\Models\AgentContext;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\User;
use App\Repositories\Contracts\AgentContextRepository;
use App\Repositories\Contracts\PromptRepository;
use App\Repositories\Contracts\PromptRunRepository;
use App\Services\Sandbox\ProjectSandbox;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Throwable;

class ClaudePromptRunner
{
    /**
     * Slug of the prompt that starts an agent that was given no task of its own.
     */
    private const KICKOFF_PROMPT_SLUG = 'agent-kickoff';

    public function __construct(
        private PromptRunRepository $promptRuns,
        private AgentContextRepository $agentContexts,
        private PromptRepository $prompts,
    ) {}

    /**
     * Create a pending prompt run for the given project in a new context — a fresh
     * claude session — and queue it for execution. Returns the freshly created record.
     *
     * A null project falls back to the permanent system project (see
     * {@see ProjectService::systemProject()}), so a run never needs a project of
     * its own.
     */
    public function queue(?Project $project, string $prompt, ?User $user = null, ?Agent $agent = null): PromptRun
    {
        return $this->queueInContext(AgentContext::start($this->projectOrSystem($project), $agent, $user), $prompt);
    }

    /**
     * Run the given agent against a project in a new context, optionally with a task prompt.
     *
     * The agent's definition (system prompt, model, tools) is applied to the
     * claude run through {@see command()}. When no prompt is given, the agent's
     * description — or a generic kickoff — stands in as the task, so the agent's
     * own system prompt drives the work.
     */
    public function queueAgent(?Project $project, Agent $agent, ?string $prompt = null, ?User $user = null): PromptRun
    {
        return $this->queueInContext(AgentContext::start($this->projectOrSystem($project), $agent, $user), $prompt);
    }

    /**
     * Create a pending prompt run in the given context and queue it for execution. The run
     * continues the context's claude session; an agent context falls back to the agent's
     * description when no prompt is given (see {@see queueAgent()}).
     */
    public function queueInContext(AgentContext $context, ?string $prompt = null): PromptRun
    {
        $agent = $context->agent;

        $run = $this->promptRuns->create([
            'agent_context_id' => $context->id,
            'prompt' => $agent !== null ? $this->agentPrompt($agent, $prompt) : (string) $prompt,
            'status' => PromptRunStatus::Pending,
        ]);

        $run->setRelation('agentContext', $context);

        // A caller may link the run to a record in the same transaction (e.g. an incoming
        // e-mail), so the job only starts once that link is committed and visible.
        RunClaudePrompt::dispatch($run)->afterCommit();

        return $run;
    }

    /**
     * Run the prompt of the given PromptRun through `claude -p` inside the
     * project's directory, streaming the result back onto the record.
     */
    public function run(PromptRun $run): PromptRun
    {
        // Read the context fresh: an earlier run of it may have stored the session id since.
        $context = $run->agentContext()->with(['project', 'agent'])->first();

        if ($context === null) {
            return $this->fail($run, 'A futtatáshoz nincs beszélgetés (context).');
        }

        // A context whose own project was deleted (project_id is null) falls back
        // to the permanent system project rather than failing — the system project
        // cannot be deleted, so this always resolves.
        $project = $context->project ?? $this->projectOrSystem(null);

        // In the sandbox, a run executes inside the project's sidecar, so it must
        // be up before we exec into it (this intentionally overrides the
        // manual-only default of plan.md II./7.3, by request — the Start/Stop
        // buttons remain for explicit control).
        //
        // We call up() unconditionally rather than gating on the stored
        // container_status: `docker compose up -d` is idempotent (a no-op when the
        // sidecar is already running) and cheap, and — crucially — the stored
        // status can be stale. A sidecar that was SIGKILLed out of band (e.g. OOM
        // when the project's own app container was built) leaves container_status
        // at "running"; a stale "running" would otherwise skip the start and send
        // the run straight into `docker compose exec` against a dead service,
        // failing with `service "claude" is not running`. up() reconciles that.
        if (config('developer-tool.sandbox.enabled')) {
            $sandbox = app(ProjectSandbox::class);
            $up = $sandbox->up($project);

            if ($up->failed()) {
                return $this->fail($run, 'A projekt sandbox-konténerét nem sikerült elindítani: '.trim($up->errorOutput()));
            }

            $sandbox->syncStatus($project);
        }

        $run->forceFill([
            'status' => PromptRunStatus::Running,
            'started_at' => now(),
        ]);
        $this->promptRuns->save($run);

        try {
            $result = $this->execute(
                $project,
                $this->command($run->prompt, $context->agent, $run, $context->session_id),
            );

            // A stored session can vanish out from under us: claude prunes old
            // sessions on its own, and sessions live inside the claude config —
            // so anything that changes where that config is read from orphans
            // them. Resuming a missing session hard-fails ("No conversation
            // found with session ID: …"). Rather than surface that, retry once
            // as a FRESH session (no --resume): the prior in-session history is
            // already gone, so continuing it is impossible anyway, and the run
            // itself should still go through. parseResult() below then records
            // the new session id onto the context.
            if ($context->session_id !== null && $this->sessionMissing($result)) {
                $result = $this->execute(
                    $project,
                    $this->command($run->prompt, $context->agent, $run, null),
                );
            }
        } catch (Throwable $exception) {
            return $this->fail($run, $exception->getMessage());
        }

        $parsed = $this->parseResult($result->output());

        $run->forceFill([
            'status' => $result->successful() ? PromptRunStatus::Completed : PromptRunStatus::Failed,
            'exit_code' => $result->exitCode(),
            'output' => $parsed['output'],
            'error_output' => $result->errorOutput(),
            'cost_usd' => $parsed['cost_usd'],
            'finished_at' => now(),
        ]);
        $this->promptRuns->save($run);

        if ($parsed['session_id'] !== null && $parsed['session_id'] !== $context->session_id) {
            $context->forceFill(['session_id' => $parsed['session_id']]);
            $this->agentContexts->save($context);
        }

        return $run;
    }

    /**
     * Whether a failed run failed because the session it tried to `--resume` no
     * longer exists. claude reports this as "No conversation found with session
     * ID: …" (on stderr, or in the json result text), with a non-zero exit. A
     * successful run is never treated as a missing session.
     */
    private function sessionMissing(ProcessResult $result): bool
    {
        if ($result->successful()) {
            return false;
        }

        return str_contains($result->errorOutput(), 'No conversation found with session ID')
            || str_contains($result->output(), 'No conversation found with session ID');
    }

    /**
     * Pull the human-readable text, the USD cost (the "credits" a run burns) and
     * the session id out of claude's `--output-format json` stdout. Falls back to
     * the raw output and a null cost and session when the payload isn't the
     * expected result object.
     *
     * @return array{output: ?string, cost_usd: ?float, session_id: ?string}
     */
    private function parseResult(string $stdout): array
    {
        $decoded = json_decode(trim($stdout), true);

        if (! is_array($decoded)) {
            return [
                'output' => $stdout === '' ? null : $stdout,
                'cost_usd' => null,
                'session_id' => null,
            ];
        }

        $text = $decoded['result'] ?? null;
        $cost = $decoded['total_cost_usd'] ?? null;
        $sessionId = $decoded['session_id'] ?? null;

        return [
            'output' => is_string($text) ? $text : $stdout,
            'cost_usd' => is_numeric($cost) ? (float) $cost : null,
            'session_id' => is_string($sessionId) && $sessionId !== '' ? $sessionId : null,
        ];
    }

    /**
     * Build the `claude -p` command line. With a session id the run resumes that
     * claude session, so it continues the conversation of its context.
     *
     * The MCP servers the run gets, and the MCP tools its agent gets beyond its own
     * tools list, are worked out by {@see AgentMcpConfig}.
     *
     * @return list<string>
     */
    public function command(string $prompt, ?Agent $agent = null, ?PromptRun $run = null, ?string $sessionId = null): array
    {
        // JSON output carries the run's usage/cost (total_cost_usd) and session id
        // alongside the text result, so both can be persisted.
        $command = [config('developer-tool.claude.binary'), '-p', $prompt, '--output-format', 'json'];

        if ($sessionId !== null && $sessionId !== '') {
            array_push($command, '--resume', $sessionId);
        }

        if ($agent !== null) {
            $mcp = new AgentMcpConfig($agent, $run);

            array_push($command, ...$this->agentOptions($agent, $mcp->sharedTools()));

            $mcpServers = $mcp->servers();

            if ($mcpServers !== []) {
                array_push($command, '--mcp-config', json_encode(['mcpServers' => $mcpServers], JSON_UNESCAPED_SLASHES));
            }
        }

        if (config('developer-tool.claude.skip_permissions')) {
            $command[] = '--dangerously-skip-permissions';
        }

        return $command;
    }

    /**
     * Resolve the task prompt for an agent run, falling back to the agent's
     * description, then to the generic kickoff prompt of the prompts table
     * (see the `PromptSeeder`), when none is supplied.
     */
    private function agentPrompt(Agent $agent, ?string $prompt): string
    {
        $prompt = trim((string) $prompt);

        if ($prompt !== '') {
            return $prompt;
        }

        $description = trim((string) $agent->description);

        return $description !== ''
            ? $description
            : $this->prompts->bySlugOrFail(self::KICKOFF_PROMPT_SLUG)->render();
    }

    /**
     * Translate an agent into the `--agents`/`--agent` CLI flags, injecting its
     * definition inline so it can run against any project regardless of what
     * agent files happen to live in that project's directory.
     *
     * An agent restricted to a tool list still gets the shared MCP tools its run
     * is entitled to (see {@see AgentMcpConfig::sharedTools()}).
     *
     * @param  list<string>  $sharedTools
     * @return list<string>
     */
    private function agentOptions(Agent $agent, array $sharedTools = []): array
    {
        $slug = $agent->slug ?: 'agent-'.$agent->id;
        $tools = AgentToolService::normalize($agent->tools);

        if ($tools !== null) {
            $tools = array_values(array_unique([...$tools, ...$sharedTools]));
        }

        $definition = array_filter([
            'description' => trim((string) $agent->description) ?: $agent->name,
            'prompt' => trim((string) $agent->system_prompt) ?: $agent->name,
            'model' => $agent->model,
            'tools' => $tools,
        ], fn ($value): bool => $value !== null && $value !== '' && $value !== []);

        $json = json_encode(
            [$slug => $definition],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        return ['--agents', $json, '--agent', $slug];
    }

    /**
     * Run the claude command for a prompt. In the sandbox it runs inside the
     * project's sidecar container (docker exec, working dir /workspace, with the
     * container's own mounted claude login); otherwise it runs directly in the
     * queue container, in the project's directory — the current, non-sandboxed
     * path (plan.md II./7, II./14 step 6).
     *
     * @param  list<string>  $command
     */
    private function execute(Project $project, array $command): ProcessResult
    {
        if (config('developer-tool.sandbox.enabled')) {
            return app(ProjectSandbox::class)->exec($project, $command, $this->timeout());
        }

        return Process::path($project->path)
            ->env($this->environment())
            ->timeout($this->timeout())
            ->run($command);
    }

    /**
     * Resolve a project for a run, falling back to the permanent system project
     * when none is given. Resolved lazily so the runner needs no extra
     * constructor dependency.
     */
    private function projectOrSystem(?Project $project): Project
    {
        return $project ?? app(ProjectService::class)->systemProject();
    }

    private function fail(PromptRun $run, string $message): PromptRun
    {
        $run->forceFill([
            'status' => PromptRunStatus::Failed,
            'error_output' => $message,
            'finished_at' => now(),
        ]);
        $this->promptRuns->save($run);

        return $run;
    }

    /**
     * @return array<string, string>
     */
    private function environment(): array
    {
        $home = config('developer-tool.claude.home');
        $configDir = config('developer-tool.claude.config_dir');

        return array_filter([
            'HOME' => $home ?: null,
            // When set, claude reads its account/credentials from here instead of
            // $HOME/.claude — this is how the runs pick a specific login (e.g. the
            // dh.hu team account). Mirrored by ClaudeAccountStatus for the UI.
            'CLAUDE_CONFIG_DIR' => $configDir ?: null,
            // Claude Code otherwise defers part of the tool list and hands the model
            // only the tools it guesses the run will need, loadable on demand through
            // its own search tool. An agent here has no such tool, and its tools list
            // is already short and deliberately picked (see AgentMcpConfig), so a
            // deferred tool is simply a tool the agent never learns it has — this is
            // what kept `send-email` from the project manager. Hand over all of them.
            'ENABLE_TOOL_SEARCH' => 'false',
        ]);
    }

    private function timeout(): int
    {
        return (int) config('developer-tool.claude.timeout', 1800);
    }
}
