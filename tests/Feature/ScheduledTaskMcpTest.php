<?php

use App\Mcp\Servers\ScheduledTaskServer;
use App\Mcp\Tools\CreateScheduledTaskTool;
use App\Mcp\Tools\DeleteScheduledTaskTool;
use App\Mcp\Tools\GetScheduledTaskTool;
use App\Mcp\Tools\ListScheduledTasksTool;
use App\Mcp\Tools\UpdateScheduledTaskTool;
use App\Models\Agent;
use App\Models\Project;
use App\Models\ScheduledTask;

beforeEach(function () {
    $this->project = Project::factory()->create(['name' => 'alpha']);
    $this->agent = Agent::factory()->create(['name' => 'backend-fejleszto']);
});

test('the server registers all scheduled task tools', function () {
    ScheduledTaskServer::tool(ListScheduledTasksTool::class);
    ScheduledTaskServer::tool(GetScheduledTaskTool::class);
    ScheduledTaskServer::tool(CreateScheduledTaskTool::class);
    ScheduledTaskServer::tool(UpdateScheduledTaskTool::class);
    ScheduledTaskServer::tool(DeleteScheduledTaskTool::class);
})->throwsNoExceptions();

test('create-scheduled-task creates a task resolving project and agent by name', function () {
    ScheduledTaskServer::tool(CreateScheduledTaskTool::class, [
        'project' => 'alpha',
        'agent' => 'backend-fejleszto',
        'name' => 'Napi összefoglaló',
        'prompt' => 'Készíts összefoglalót.',
        'cron_expression' => '0 6 * * *',
    ])->assertOk();

    $task = ScheduledTask::sole();
    expect($task->name)->toBe('Napi összefoglaló')
        ->and($task->project_id)->toBe($this->project->id)
        ->and($task->agent_id)->toBe($this->agent->id)
        ->and($task->cron_expression)->toBe('0 6 * * *')
        ->and($task->is_active)->toBeTrue()
        // Seeded so it starts from the next occurrence, not a past one.
        ->and($task->last_run_at)->not->toBeNull();
});

test('create-scheduled-task errors on an unknown project or agent', function () {
    ScheduledTaskServer::tool(CreateScheduledTaskTool::class, [
        'project' => 'nope',
        'agent' => 'backend-fejleszto',
        'name' => 'X',
        'prompt' => 'Y',
        'cron_expression' => '0 6 * * *',
    ])->assertHasErrors();

    ScheduledTaskServer::tool(CreateScheduledTaskTool::class, [
        'project' => 'alpha',
        'agent' => 'nincs-ilyen',
        'name' => 'X',
        'prompt' => 'Y',
        'cron_expression' => '0 6 * * *',
    ])->assertHasErrors();

    expect(ScheduledTask::count())->toBe(0);
});

test('create-scheduled-task rejects an invalid cron expression and a duplicate name', function () {
    ScheduledTaskServer::tool(CreateScheduledTaskTool::class, [
        'project' => 'alpha',
        'agent' => 'backend-fejleszto',
        'name' => 'X',
        'prompt' => 'Y',
        'cron_expression' => 'not a cron',
    ])->assertHasErrors();

    ScheduledTask::factory()->create(['name' => 'Foglalt név']);

    ScheduledTaskServer::tool(CreateScheduledTaskTool::class, [
        'project' => 'alpha',
        'agent' => 'backend-fejleszto',
        'name' => 'Foglalt név',
        'prompt' => 'Y',
        'cron_expression' => '0 6 * * *',
    ])->assertHasErrors();
});

test('list-scheduled-tasks lists tasks and filters by project', function () {
    ScheduledTask::factory()->for($this->project)->for($this->agent)->create(['name' => 'alpha feladat']);
    ScheduledTask::factory()->create(['name' => 'másik projekt feladata']); // other project

    ScheduledTaskServer::tool(ListScheduledTasksTool::class, [])
        ->assertOk()
        ->assertSee('alpha feladat')
        ->assertSee('másik projekt feladata');

    ScheduledTaskServer::tool(ListScheduledTasksTool::class, ['project' => 'alpha'])
        ->assertOk()
        ->assertSee('alpha feladat')
        ->assertDontSee('másik projekt feladata');
});

test('get-scheduled-task reads a task by id and errors on an unknown id', function () {
    $task = ScheduledTask::factory()->for($this->project)->for($this->agent)->create(['name' => 'Olvasandó']);

    ScheduledTaskServer::tool(GetScheduledTaskTool::class, ['scheduled_task_id' => $task->id])
        ->assertOk()
        ->assertSee('Olvasandó')
        ->assertSee('backend-fejleszto');

    ScheduledTaskServer::tool(GetScheduledTaskTool::class, ['scheduled_task_id' => 999999])
        ->assertHasErrors();
});

test('update-scheduled-task changes fields and reassigns the agent by name', function () {
    $task = ScheduledTask::factory()->for($this->project)->create();
    $other = Agent::factory()->create(['name' => 'tesztelo']);

    ScheduledTaskServer::tool(UpdateScheduledTaskTool::class, [
        'scheduled_task_id' => $task->id,
        'agent' => 'tesztelo',
        'cron_expression' => '0 8 * * 1',
        'is_active' => false,
    ])->assertOk();

    expect($task->fresh())
        ->agent_id->toBe($other->id)
        ->cron_expression->toBe('0 8 * * 1')
        ->is_active->toBeFalse();
});

test('update-scheduled-task errors on an unknown id', function () {
    ScheduledTaskServer::tool(UpdateScheduledTaskTool::class, [
        'scheduled_task_id' => 999999,
        'is_active' => false,
    ])->assertHasErrors();
});

test('delete-scheduled-task removes a task', function () {
    $task = ScheduledTask::factory()->create();

    ScheduledTaskServer::tool(DeleteScheduledTaskTool::class, ['scheduled_task_id' => $task->id])
        ->assertOk();

    expect(ScheduledTask::count())->toBe(0);
});
