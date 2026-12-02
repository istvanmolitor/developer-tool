<?php

use App\Models\Agent;
use App\Models\AgentContext;
use App\Models\McpToolCall;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
});

function makeCall(array $attributes = []): McpToolCall
{
    return McpToolCall::create(array_merge([
        'prompt_run_id' => null,
        'server' => 'tasks',
        'tool' => 'get-task',
        'arguments' => ['task_id' => 1],
        'status' => 'ok',
        'result' => '{"ok":true}',
        'error_message' => null,
        'duration_ms' => 12,
    ], $attributes));
}

/**
 * A run on a project, as a given agent — the context a call derives from.
 */
function runForContext(Project $project, Agent $agent): PromptRun
{
    $context = AgentContext::factory()->create([
        'project_id' => $project->id,
        'agent_id' => $agent->id,
    ]);

    return PromptRun::factory()->create(['agent_context_id' => $context->id]);
}

test('the index lists the logged calls with the filter options', function () {
    makeCall(['server' => 'tasks', 'tool' => 'get-task']);
    makeCall(['server' => 'agents', 'tool' => 'list-agents', 'status' => 'error']);

    $this->actingAs($this->user)
        ->get(route('mcp-tool-calls.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('McpToolCalls/Index')
            ->has('calls.data', 2)
            ->where('servers', ['agents', 'tasks'])
            ->where('tools', ['get-task', 'list-agents'])
            ->has('statuses', 2)
        );
});

test('the index filters by server', function () {
    makeCall(['server' => 'tasks', 'tool' => 'get-task']);
    makeCall(['server' => 'agents', 'tool' => 'list-agents']);

    $this->actingAs($this->user)
        ->get(route('mcp-tool-calls.index', ['server' => 'agents']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('calls.data', 1)
            ->where('calls.data.0.tool', 'list-agents')
        );
});

test('the index filters by status', function () {
    makeCall(['status' => 'ok']);
    makeCall(['status' => 'error', 'tool' => 'bad-tool']);

    $this->actingAs($this->user)
        ->get(route('mcp-tool-calls.index', ['status' => 'error']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('calls.data', 1)
            ->where('calls.data.0.tool', 'bad-tool')
        );
});

test('the index filters by project and agent through the run', function () {
    $alpha = Project::factory()->create(['name' => 'alpha']);
    $beta = Project::factory()->create(['name' => 'beta']);
    $ann = Agent::factory()->create(['name' => 'ann']);
    $bob = Agent::factory()->create(['name' => 'bob']);

    makeCall(['prompt_run_id' => runForContext($alpha, $ann)->id, 'tool' => 'alpha-ann']);
    makeCall(['prompt_run_id' => runForContext($beta, $bob)->id, 'tool' => 'beta-bob']);

    $this->actingAs($this->user)
        ->get(route('mcp-tool-calls.index', ['project' => $alpha->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('calls.data', 1)
            ->where('calls.data.0.tool', 'alpha-ann')
        );

    $this->actingAs($this->user)
        ->get(route('mcp-tool-calls.index', ['agent' => $bob->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('calls.data', 1)
            ->where('calls.data.0.tool', 'beta-bob')
        );
});

test('the index does not carry the large result body', function () {
    makeCall(['result' => str_repeat('x', 5000)]);

    $this->actingAs($this->user)
        ->get(route('mcp-tool-calls.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('calls.data.0')
            ->missing('calls.data.0.result')
        );
});

test('the show page carries the call arguments, result, error and its run', function () {
    $project = Project::factory()->create(['name' => 'alpha']);
    $agent = Agent::factory()->create(['name' => 'tester']);
    $run = runForContext($project, $agent);

    $call = makeCall([
        'prompt_run_id' => $run->id,
        'arguments' => ['task_id' => 42],
        'result' => '{"task":"x"}',
        'error_message' => 'boom',
        'status' => 'error',
    ]);

    $this->actingAs($this->user)
        ->get(route('mcp-tool-calls.show', $call))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('McpToolCalls/Show')
            ->where('call.id', $call->id)
            ->where('call.arguments.task_id', 42)
            ->where('call.result', '{"task":"x"}')
            ->where('call.error_message', 'boom')
            ->where('call.prompt_run.id', $run->id)
            ->where('call.prompt_run.project.name', 'alpha')
            ->where('call.prompt_run.agent.name', 'tester')
        );
});

test('guests cannot see a call page', function () {
    $call = makeCall();

    $this->get(route('mcp-tool-calls.show', $call))->assertRedirect(route('login'));
});

test('details returns the arguments, result and error of a single call as json', function () {
    $call = makeCall([
        'arguments' => ['task_id' => 42],
        'result' => '{"task":"x"}',
        'error_message' => 'boom',
        'status' => 'error',
    ]);

    $this->actingAs($this->user)
        ->getJson(route('mcp-tool-calls.details', $call))
        ->assertOk()
        ->assertJson([
            'id' => $call->id,
            'arguments' => ['task_id' => 42],
            'result' => '{"task":"x"}',
            'error_message' => 'boom',
        ]);
});

test('guests cannot see the mcp tool calls', function () {
    $this->get(route('mcp-tool-calls.index'))->assertRedirect(route('login'));
});

test('the agent and project of a call are derived from its run for the list', function () {
    $project = Project::factory()->create(['name' => 'alpha']);
    $agent = Agent::factory()->create(['name' => 'tester']);

    makeCall(['prompt_run_id' => runForContext($project, $agent)->id]);

    $this->actingAs($this->user)
        ->get(route('mcp-tool-calls.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calls.data.0.prompt_run.project.name', 'alpha')
            ->where('calls.data.0.prompt_run.agent.name', 'tester')
        );
});
