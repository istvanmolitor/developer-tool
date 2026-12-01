<?php

use App\Models\AgentContext;
use App\Models\McpToolCall;
use App\Models\PromptRun;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $context = AgentContext::factory()->create();
    $this->run = PromptRun::factory()->create(['agent_context_id' => $context->id]);
});

test('the run details include the mcp tool calls the run made, oldest first', function () {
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
        ->getJson(route('prompt-runs.show', $this->run))
        ->assertOk()
        ->assertJsonCount(2, 'mcp_calls')
        ->assertJsonPath('mcp_calls.0.tool', 'get-task')
        ->assertJsonPath('mcp_calls.0.server', 'tasks')
        ->assertJsonPath('mcp_calls.0.status', 'ok')
        ->assertJsonPath('mcp_calls.1.tool', 'send-message')
        ->assertJsonPath('mcp_calls.1.status', 'error');
});

test('a run with no mcp calls returns an empty list', function () {
    $this->actingAs($this->user)
        ->getJson(route('prompt-runs.show', $this->run))
        ->assertOk()
        ->assertJsonCount(0, 'mcp_calls');
});
