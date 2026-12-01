<?php

use App\Mcp\Servers\TaskServer;
use App\Mcp\Tools\GetTaskTool;
use App\Models\McpToolCall;
use App\Models\Project;
use App\Models\Task;
use App\Services\McpToolCallLogger;

test('a successful tool call is logged with its arguments and result', function () {
    $project = Project::factory()->create();
    $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Alpha feladat']);

    TaskServer::tool(GetTaskTool::class, ['task_id' => $task->id])->assertOk();

    $call = McpToolCall::sole();

    expect($call->tool)->toBe('get-task')
        ->and($call->status->value)->toBe('ok')
        ->and($call->arguments)->toBe(['task_id' => $task->id])
        ->and($call->result)->toContain('Alpha feladat')
        ->and($call->duration_ms)->toBeGreaterThanOrEqual(0)
        // No prompt run in a test context, so the call has no attributed agent.
        ->and($call->prompt_run_id)->toBeNull();
});

test('a tool that returns an error response is logged as an error', function () {
    // get-task with a non-existent id returns Response::error(), which the base
    // tool records as a failed call.
    TaskServer::tool(GetTaskTool::class, ['task_id' => 999999]);

    $call = McpToolCall::sole();

    expect($call->tool)->toBe('get-task')
        ->and($call->status->value)->toBe('error');
});

test('a tool whose run throws is logged as an error and still surfaces the failure', function () {
    // Missing the required task_id makes validation throw inside run(); the base
    // tool logs the error and re-throws so the runtime reports it.
    $response = TaskServer::tool(GetTaskTool::class, []);

    $response->assertHasErrors();

    $call = McpToolCall::sole();

    expect($call->tool)->toBe('get-task')
        ->and($call->status->value)->toBe('error')
        ->and($call->error_message)->not->toBeNull();
});

test('a logging failure never breaks the tool call', function () {
    $project = Project::factory()->create();
    $task = Task::factory()->create(['project_id' => $project->id]);

    $this->mock(McpToolCallLogger::class)
        ->shouldReceive('log')
        ->andThrow(new RuntimeException('log store is down'));

    // The tool still answers normally even though logging blew up.
    TaskServer::tool(GetTaskTool::class, ['task_id' => $task->id])->assertOk();

    expect(McpToolCall::count())->toBe(0);
});
