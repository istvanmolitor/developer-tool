<?php

use App\Enums\PromptRunStatus;
use App\Jobs\RunClaudePrompt;
use App\Models\Agent;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\PromptRun;
use App\Services\ClaudePromptRunner;
use App\Services\ProjectService;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->projectsPath = sys_get_temp_dir().'/dev-tool-'.uniqid();
    mkdir($this->projectsPath.'/alpha', 0755, true);

    config([
        'developer-tool.projects_path' => $this->projectsPath,
        'developer-tool.claude.binary' => 'claude',
        'developer-tool.claude.skip_permissions' => true,
    ]);

    $this->alpha = Project::factory()->create(['name' => 'alpha', 'path' => $this->projectsPath.'/alpha']);
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->projectsPath));
});

test('the command includes the skip-permissions flag when enabled', function () {
    $command = app(ClaudePromptRunner::class)->command('Do the thing');

    expect($command)->toBe(['claude', '-p', 'Do the thing', '--output-format', 'json', '--dangerously-skip-permissions']);
});

test('the command omits the skip-permissions flag when disabled', function () {
    config(['developer-tool.claude.skip_permissions' => false]);

    $command = app(ClaudePromptRunner::class)->command('Do the thing');

    expect($command)->toBe(['claude', '-p', 'Do the thing', '--output-format', 'json']);
});

test('the command requests json output so usage can be captured', function () {
    $command = app(ClaudePromptRunner::class)->command('Do the thing');

    $formatIndex = array_search('--output-format', $command, true);
    expect($formatIndex)->not->toBeFalse();
    expect($command[$formatIndex + 1])->toBe('json');
});

test('an agent is injected into the command as --agents/--agent flags', function () {
    $agent = Agent::factory()->create([
        'name' => 'Kód Átnéző',
        'slug' => 'code-reviewer',
        'description' => 'Átnézi a kódot.',
        'system_prompt' => 'Te egy alapos kódátnéző vagy.',
        'model' => 'claude-sonnet-5',
        'tools' => ['Read', 'Grep'],
    ]);

    $command = app(ClaudePromptRunner::class)->command('Nézd át a diffet', $agent);

    expect($command[0])->toBe('claude');
    expect($command[1])->toBe('-p');
    expect($command[2])->toBe('Nézd át a diffet');

    $agentsIndex = array_search('--agents', $command, true);
    expect($agentsIndex)->not->toBeFalse();

    $definition = json_decode($command[$agentsIndex + 1], true);
    $slug = $command[array_search('--agent', $command, true) + 1];

    expect($slug)->toBe('code-reviewer');
    expect($definition[$slug])->toMatchArray([
        'description' => 'Átnézi a kódot.',
        'prompt' => 'Te egy alapos kódátnéző vagy.',
        'model' => 'claude-sonnet-5',
        'tools' => ['Read', 'Grep'],
    ]);
});

test('an agent allowed task tools gets the tasks mcp server', function () {
    $agent = Agent::factory()->create(['tools' => ['Read', 'mcp__tasks__create-task']]);

    $command = app(ClaudePromptRunner::class)->command('Vedd fel a kérést', $agent);

    $configIndex = array_search('--mcp-config', $command, true);
    expect($configIndex)->not->toBeFalse();
    expect(json_decode($command[$configIndex + 1], true)['mcpServers']['tasks'])->toBe([
        'command' => 'php',
        'args' => [base_path('artisan'), 'mcp:start', 'tasks'],
    ]);
});

test('an agent without task tools gets no mcp config', function () {
    $agent = Agent::factory()->create(['tools' => ['Read', 'Grep']]);

    expect(app(ClaudePromptRunner::class)->command('Nézd át', $agent))->not->toContain('--mcp-config');
});

test('an agent allowed agent tools gets the agents mcp server', function () {
    $agent = Agent::factory()->create(['tools' => ['Read', 'mcp__agents__run-agent']]);

    $command = app(ClaudePromptRunner::class)->command('Delegálj', $agent);

    $configIndex = array_search('--mcp-config', $command, true);
    expect($configIndex)->not->toBeFalse();
    expect(json_decode($command[$configIndex + 1], true)['mcpServers']['agents'])->toBe([
        'command' => 'php',
        'args' => [base_path('artisan'), 'mcp:start', 'agents'],
    ]);
});

test('an agent allowed docs tools gets the docs mcp server', function () {
    $agent = Agent::factory()->create(['tools' => ['Read', 'mcp__docs__sync-documents']]);

    $command = app(ClaudePromptRunner::class)->command('Töltsd be', $agent);

    $configIndex = array_search('--mcp-config', $command, true);
    expect($configIndex)->not->toBeFalse();
    expect(json_decode($command[$configIndex + 1], true)['mcpServers']['docs'])->toBe([
        'command' => 'php',
        'args' => [base_path('artisan'), 'mcp:start', 'docs'],
    ]);
});

test('an agent without agent or docs tools gets neither server', function () {
    $agent = Agent::factory()->create(['tools' => ['Read', 'mcp__tasks__create-task']]);

    $command = app(ClaudePromptRunner::class)->command('Dolgozz', $agent);

    $servers = json_decode($command[array_search('--mcp-config', $command, true) + 1], true)['mcpServers'];
    expect($servers)->not->toHaveKey('agents');
    expect($servers)->not->toHaveKey('docs');
});

test('an agent with a mailbox gives the run the mail mcp server and the reply tool', function () {
    Process::fake();
    $agent = Agent::factory()->create(['tools' => ['Read', 'mcp__tasks__create-task']]);
    Mailbox::factory()->create(['agent_id' => $agent->id]);
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id, 'agent_id' => $agent->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    Process::assertRan(function ($process) use ($run) {
        $command = $process->command;
        $mcpConfig = json_decode($command[array_search('--mcp-config', $command, true) + 1], true);
        $agents = json_decode($command[array_search('--agents', $command, true) + 1], true);

        return array_keys($mcpConfig['mcpServers']) === ['tasks', 'mail']
            && $mcpConfig['mcpServers']['tasks']['env'] === [
                'DEVELOPER_TOOL_LOG_PROMPT_RUN_ID' => (string) $run->id,
                'DEVELOPER_TOOL_PROMPT_RUN_ID' => (string) $run->id,
            ]
            && $mcpConfig['mcpServers']['mail'] === [
                'command' => 'php',
                'args' => [base_path('artisan'), 'mcp:start', 'mail'],
                'env' => [
                    'DEVELOPER_TOOL_LOG_PROMPT_RUN_ID' => (string) $run->id,
                    'DEVELOPER_TOOL_PROMPT_RUN_ID' => (string) $run->id,
                ],
            ]
            && reset($agents)['tools'] === [
                'Read',
                'mcp__tasks__create-task',
                'mcp__mail__reply-email',
                'mcp__mail__send-email',
                'mcp__mail__search-mail',
            ];
    });
});

test('an agent allowed questionnaire tools gives the run the questionnaires mcp server', function () {
    Process::fake();
    $agent = Agent::factory()->create(['tools' => ['Read', 'mcp__questionnaires__create-questionnaire']]);
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id, 'agent_id' => $agent->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    Process::assertRan(function ($process) use ($run) {
        $command = $process->command;
        $mcpConfig = json_decode($command[array_search('--mcp-config', $command, true) + 1], true);

        return $mcpConfig['mcpServers']['questionnaires'] === [
            'command' => 'php',
            'args' => [base_path('artisan'), 'mcp:start', 'questionnaires'],
            'env' => [
                'DEVELOPER_TOOL_LOG_PROMPT_RUN_ID' => (string) $run->id,
                'DEVELOPER_TOOL_PROMPT_RUN_ID' => (string) $run->id,
            ],
        ];
    });
});

test('a run hands the model every tool it is allowed, with no deferred loading', function () {
    Process::fake();
    $agent = Agent::factory()->create(['tools' => ['Read', 'mcp__tasks__create-task']]);
    Mailbox::factory()->create(['agent_id' => $agent->id]);
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id, 'agent_id' => $agent->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    Process::assertRan(fn ($process): bool => ($process->environment['ENABLE_TOOL_SEARCH'] ?? null) === 'false');
});

test('an agent without a mailbox gets no mail mcp server', function () {
    Process::fake();
    $agent = Agent::factory()->create(['tools' => ['Read', 'mcp__tasks__next-task']]);
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id, 'agent_id' => $agent->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    Process::assertRan(function ($process) {
        $command = $process->command;
        $mcpConfig = json_decode($command[array_search('--mcp-config', $command, true) + 1], true);

        return ! array_key_exists('mail', $mcpConfig['mcpServers']);
    });
});

test('an agent allowed message tools gets the messages mcp server bound to the run', function () {
    Process::fake();
    $agent = Agent::factory()->create(['tools' => ['Read', 'mcp__messages__send-message']]);
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id, 'agent_id' => $agent->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    Process::assertRan(function ($process) use ($run) {
        $command = $process->command;
        $mcpConfig = json_decode($command[array_search('--mcp-config', $command, true) + 1], true);

        return $mcpConfig['mcpServers']['messages'] === [
            'command' => 'php',
            'args' => [base_path('artisan'), 'mcp:start', 'messages'],
            'env' => [
                'DEVELOPER_TOOL_LOG_PROMPT_RUN_ID' => (string) $run->id,
                'DEVELOPER_TOOL_PROMPT_RUN_ID' => (string) $run->id,
            ],
        ];
    });
});

test('an agent without mcp tools gets no mcp servers and no extra tools in a run', function () {
    Process::fake();
    $agent = Agent::factory()->create(['tools' => ['Read', 'Grep']]);
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id, 'agent_id' => $agent->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    Process::assertRan(function ($process) {
        $command = $process->command;
        $agents = json_decode($command[array_search('--agents', $command, true) + 1], true);

        return ! in_array('--mcp-config', $command, true)
            && reset($agents)['tools'] === ['Read', 'Grep'];
    });
});

test('the command omits agent flags when no agent is given', function () {
    $command = app(ClaudePromptRunner::class)->command('Do the thing');

    expect($command)->not->toContain('--agents');
    expect($command)->not->toContain('--agent');
});

test('queueAgent creates a pending run bound to the agent and dispatches it', function () {
    Queue::fake();

    $agent = Agent::factory()->create(['name' => 'Builder']);

    $run = app(ClaudePromptRunner::class)->queueAgent($this->alpha, $agent, 'Építsd meg');

    expect($run->status)->toBe(PromptRunStatus::Pending);
    expect($run->agentContext->agent_id)->toBe($agent->id);
    expect($run->agentContext->project_id)->toBe($this->alpha->id);
    expect($run->prompt)->toBe('Építsd meg');

    Queue::assertPushed(RunClaudePrompt::class);
});

test('queueAgent falls back to the agent description when no prompt is given', function () {
    Queue::fake();

    $agent = Agent::factory()->create(['description' => 'Takarítja a kódot.']);

    $run = app(ClaudePromptRunner::class)->queueAgent($this->alpha, $agent);

    expect($run->prompt)->toBe('Takarítja a kódot.');
});

test('a successful process marks the run completed with output', function () {
    Process::fake([
        '*' => Process::result(output: 'Done!', exitCode: 0),
    ]);

    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    expect($run->fresh())
        ->status->toBe(PromptRunStatus::Completed)
        ->exit_code->toBe(0)
        ->output->toContain('Done!');
});

test('a json result is parsed into its text and persisted cost', function () {
    Process::fake([
        '*' => Process::result(
            output: json_encode([
                'type' => 'result',
                'subtype' => 'success',
                'is_error' => false,
                'result' => 'A README fájl elkészült.',
                'total_cost_usd' => 0.0123456,
            ]),
            exitCode: 0,
        ),
    ]);

    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    expect($run->fresh())
        ->status->toBe(PromptRunStatus::Completed)
        ->output->toBe('A README fájl elkészült.')
        ->cost_usd->toEqual('0.012346');
});

test('a non-json result keeps the raw output and leaves the cost null', function () {
    Process::fake([
        '*' => Process::result(output: 'Plain text result', exitCode: 0),
    ]);

    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    expect($run->fresh())
        ->output->toContain('Plain text result')
        ->cost_usd->toBeNull();
});

test('a failing process marks the run failed with its error output', function () {
    Process::fake([
        '*' => Process::result(output: '', errorOutput: 'boom', exitCode: 1),
    ]);

    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    expect($run->fresh())
        ->status->toBe(PromptRunStatus::Failed)
        ->exit_code->toBe(1)
        ->error_output->toContain('boom');
});

test('a run whose project was deleted falls back to the system project', function () {
    config(['developer-tool.sandbox.enabled' => false]);
    Process::fake();

    // Deleting the project nulls the run's project_id (null-on-delete). Rather than
    // fail, the run now falls back to the permanent system project and executes there.
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id])->create();
    $this->alpha->delete();
    $run->refresh();

    app(ClaudePromptRunner::class)->run($run);

    $system = app(ProjectService::class)->systemProject();

    expect($run->fresh()->status)->toBe(PromptRunStatus::Completed);
    Process::assertRan(fn ($process) => $process->path === $system->path);
});

test('a run stores the claude session id on its context', function () {
    Process::fake([
        '*' => Process::result(output: json_encode(['result' => 'Kész.', 'session_id' => 'session-abc']), exitCode: 0),
    ]);
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    expect($run->agentContext->fresh()->session_id)->toBe('session-abc');
});

test('a run in a context with a session resumes that session', function () {
    Process::fake();
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id, 'session_id' => 'session-abc'])->create();

    app(ClaudePromptRunner::class)->run($run);

    Process::assertRan(fn ($process) => array_slice($process->command, 5, 2) === ['--resume', 'session-abc']);
});

test('a run in a new context starts a new session', function () {
    Process::fake();
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id])->create();

    app(ClaudePromptRunner::class)->run($run);

    Process::assertRan(fn ($process) => ! in_array('--resume', $process->command, true));
});

test('a run whose stored session no longer exists retries once as a fresh session', function () {
    Process::fake([
        '*' => function ($process) {
            // Resuming the stored session fails because it is gone (pruned, or
            // orphaned by a config move).
            if (in_array('--resume', (array) $process->command, true)) {
                return Process::result(
                    output: '',
                    errorOutput: 'No conversation found with session ID: session-gone',
                    exitCode: 1,
                );
            }

            // The fallback run (no --resume) starts a fresh session and succeeds.
            return Process::result(
                output: json_encode(['result' => 'fresh start', 'session_id' => 'session-new']),
                exitCode: 0,
            );
        },
    ]);

    $run = PromptRun::factory()->inContext([
        'project_id' => $this->alpha->id,
        'session_id' => 'session-gone',
    ])->create();

    app(ClaudePromptRunner::class)->run($run);

    expect($run->fresh()->status)->toBe(PromptRunStatus::Completed)
        ->and($run->fresh()->output)->toBe('fresh start')
        // The context is re-pointed at the new session for subsequent runs.
        ->and($run->agentContext->fresh()->session_id)->toBe('session-new');

    Process::assertRan(fn ($process) => in_array('--resume', (array) $process->command, true));
    Process::assertRan(fn ($process) => ! in_array('--resume', (array) $process->command, true));
});

test('a run whose session resumes normally does not retry', function () {
    Process::fake([
        '*' => Process::result(output: json_encode(['result' => 'resumed', 'session_id' => 'session-abc']), exitCode: 0),
    ]);
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id, 'session_id' => 'session-abc'])->create();

    app(ClaudePromptRunner::class)->run($run);

    // A successful resume must run claude exactly once — no needless second run.
    Process::assertRanTimes(fn () => true, 1);
    expect($run->fresh()->output)->toBe('resumed');
});

test('queueAgent runs each prompt in a context of its own', function () {
    Queue::fake();
    $agent = Agent::factory()->create();
    $runner = app(ClaudePromptRunner::class);

    $first = $runner->queueAgent($this->alpha, $agent, 'Első feladat');
    $second = $runner->queueAgent($this->alpha, $agent, 'Második feladat');

    expect($first->agent_context_id)->not->toBe($second->agent_context_id);
});
