<?php

use App\Models\Agent;
use App\Models\Project;
use App\Models\ScheduledTask;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array<string, mixed>
 */
function scheduledTaskPayload(array $overrides = []): array
{
    return [
        'name' => 'Napi összefoglaló',
        'prompt' => 'Készíts napi összefoglalót a projekt állapotáról.',
        'cron_expression' => '0 6 * * *',
        'is_active' => true,
        ...$overrides,
    ];
}

/**
 * @return array<string, mixed>
 */
function scheduledTaskPayloadWithRefs(array $overrides = []): array
{
    return scheduledTaskPayload([
        'agent_id' => Agent::factory()->create()->id,
        'project_id' => Project::factory()->create()->id,
        ...$overrides,
    ]);
}

test('guests are redirected from the scheduled tasks index', function () {
    $this->get(route('scheduled-tasks.index'))->assertRedirect(route('login'));
});

test('the scheduled tasks index lists every task', function () {
    ScheduledTask::factory()->count(2)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('scheduled-tasks.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ScheduledTasks/Index')
            ->has('scheduledTasks', 2)
        );
});

test('a scheduled task can be created', function () {
    $agent = Agent::factory()->create();
    $project = Project::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('scheduled-tasks.store'), scheduledTaskPayload([
            'agent_id' => $agent->id,
            'project_id' => $project->id,
        ]))
        ->assertRedirect(route('scheduled-tasks.index'));

    expect(ScheduledTask::sole())
        ->name->toBe('Napi összefoglaló')
        ->cron_expression->toBe('0 6 * * *')
        ->agent_id->toBe($agent->id)
        ->project_id->toBe($project->id)
        ->is_active->toBeTrue();
});

test('a scheduled task requires its core fields', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('scheduled-tasks.store'), [])
        ->assertSessionHasErrors(['name', 'prompt', 'agent_id', 'project_id', 'cron_expression']);

    $this->assertDatabaseCount('scheduled_tasks', 0);
});

test('a scheduled task rejects an invalid cron expression', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('scheduled-tasks.store'), scheduledTaskPayloadWithRefs(['cron_expression' => 'not a cron']))
        ->assertSessionHasErrors('cron_expression');

    $this->assertDatabaseCount('scheduled_tasks', 0);
});

test('a scheduled task accepts a custom cron expression', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('scheduled-tasks.store'), scheduledTaskPayloadWithRefs(['cron_expression' => '*/15 * * * *']))
        ->assertSessionHasNoErrors();

    expect(ScheduledTask::sole()->cron_expression)->toBe('*/15 * * * *');
});

test('a scheduled task rejects a duplicate name and an unknown agent', function () {
    ScheduledTask::factory()->create(['name' => 'Napi összefoglaló']);

    $this->actingAs(User::factory()->create())
        ->post(route('scheduled-tasks.store'), scheduledTaskPayloadWithRefs(['agent_id' => 999_999]))
        ->assertSessionHasErrors(['name', 'agent_id']);
});

test('a scheduled task can be updated', function () {
    $task = ScheduledTask::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('scheduled-tasks.update', $task), scheduledTaskPayload([
            'agent_id' => $task->agent_id,
            'project_id' => $task->project_id,
            'name' => 'Heti riport',
            'cron_expression' => '0 8 * * 1',
            'is_active' => false,
        ]))
        ->assertRedirect(route('scheduled-tasks.index'));

    expect($task->fresh())
        ->name->toBe('Heti riport')
        ->cron_expression->toBe('0 8 * * 1')
        ->is_active->toBeFalse();
});

test('a scheduled task can be deleted', function () {
    $task = ScheduledTask::factory()->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('scheduled-tasks.destroy', $task))
        ->assertRedirect(route('scheduled-tasks.index'));

    $this->assertDatabaseMissing('scheduled_tasks', ['id' => $task->id]);
});

test('deleting an agent keeps its scheduled task but clears the assignment', function () {
    $agent = Agent::factory()->create();
    $task = ScheduledTask::factory()->for($agent)->create();

    $agent->delete();

    expect($task->fresh())->not->toBeNull()
        ->agent_id->toBeNull();
});

test('the scheduled task edit page offers the agents and shows the assigned one', function () {
    $agent = Agent::factory()->create(['name' => 'backend-fejleszto']);
    $task = ScheduledTask::factory()->for($agent)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('scheduled-tasks.edit', $task))
        ->assertInertia(fn (Assert $page) => $page
            ->component('ScheduledTasks/Edit')
            ->where('scheduledTask.agent_id', $agent->id)
            ->where('agents.0.name', 'backend-fejleszto'));
});
