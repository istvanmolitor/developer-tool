<?php

use App\Models\AgentContext;
use App\Models\McpToolCall;
use App\Models\PromptRun;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $context = AgentContext::factory()->create();
    $this->run = PromptRun::factory()->create(['agent_context_id' => $context->id]);
});

test('guests are redirected from a run page', function () {
    $this->get(route('prompt-runs.show', $this->run))->assertRedirect(route('login'));
});

test('the run page lists the mcp tool calls the run made, oldest first', function () {
    McpToolCall::create([
        'prompt_run_id' => $this->run->id,
        'server' => 'tasks',
        'tool' => 'get-task',
        'arguments' => ['task_id' => 1],
        'status' => 'ok',
        'duration_ms' => 10,
    ]);
    McpToolCall::create([
        'prompt_run_id' => $this->run->id,
        'server' => 'messages',
        'tool' => 'send-message',
        'arguments' => [],
        'status' => 'error',
        'duration_ms' => 20,
    ]);

    // A call from another run must not leak into this run's details.
    $other = PromptRun::factory()->create(['agent_context_id' => AgentContext::factory()->create()->id]);
    McpToolCall::create([
        'prompt_run_id' => $other->id,
        'server' => 'tasks',
        'tool' => 'list-tasks',
        'status' => 'ok',
    ]);

    $this->actingAs($this->user)
        ->get(route('prompt-runs.show', $this->run))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('PromptRuns/Show')
            ->where('run.id', $this->run->id)
            ->has('mcpCalls', 2)
            ->where('mcpCalls.0.tool', 'get-task')
            ->where('mcpCalls.0.server', 'tasks')
            ->where('mcpCalls.0.status', 'ok')
            ->where('mcpCalls.1.tool', 'send-message')
            ->where('mcpCalls.1.status', 'error')
        );
});

test('a run page with no mcp calls shows an empty list', function () {
    $this->actingAs($this->user)
        ->get(route('prompt-runs.show', $this->run))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('PromptRuns/Show')
            ->has('mcpCalls', 0)
        );
});
