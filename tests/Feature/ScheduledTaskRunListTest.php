<?php

use App\Enums\PromptRunStatus;
use App\Models\Agent;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\ScheduledTask;
use App\Models\ScheduledTaskRun;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected from the scheduled task runs list', function () {
    $this->get(route('scheduled-task-runs.index'))->assertRedirect(route('login'));
});

test('the list shows each firing with its task, project, agent and prompt run', function () {
    $project = Project::factory()->create(['name' => 'alpha']);
    $agent = Agent::factory()->create(['name' => 'backend-fejleszto']);
    $task = ScheduledTask::factory()->create(['name' => 'Napi összefoglaló']);

    $run = PromptRun::factory()
        ->inContext(['project_id' => $project->id, 'agent_id' => $agent->id])
        ->completed()
        ->create();

    ScheduledTaskRun::create([
        'scheduled_task_id' => $task->id,
        'prompt_run_id' => $run->id,
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('scheduled-task-runs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ScheduledTaskRuns/Index')
            ->has('runs.data', 1)
            ->where('runs.data.0.scheduled_task.name', 'Napi összefoglaló')
            ->where('runs.data.0.prompt_run.id', $run->id)
            ->where('runs.data.0.prompt_run.status', 'completed')
            ->where('runs.data.0.prompt_run.project.name', 'alpha')
            ->where('runs.data.0.prompt_run.agent.name', 'backend-fejleszto')
        );
});

test('the list is newest first and can sort oldest first', function () {
    $older = ScheduledTaskRun::factory()->create();
    $newer = ScheduledTaskRun::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('scheduled-task-runs.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('runs.data.0.id', $newer->id)
            ->where('runs.data.1.id', $older->id)
        );

    $this->actingAs($user)
        ->get(route('scheduled-task-runs.index', ['sort' => 'oldest']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('runs.data.0.id', $older->id)
            ->where('runs.data.1.id', $newer->id)
        );
});

test('the list filters by scheduled task', function () {
    $taskA = ScheduledTask::factory()->create(['name' => 'A feladat']);
    $taskB = ScheduledTask::factory()->create(['name' => 'B feladat']);
    ScheduledTaskRun::create(['scheduled_task_id' => $taskA->id, 'prompt_run_id' => PromptRun::factory()->create()->id]);
    ScheduledTaskRun::create(['scheduled_task_id' => $taskB->id, 'prompt_run_id' => PromptRun::factory()->create()->id]);

    $this->actingAs(User::factory()->create())
        ->get(route('scheduled-task-runs.index', ['scheduled_task' => $taskA->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('runs.data', 1)
            ->where('runs.data.0.scheduled_task.name', 'A feladat')
        );
});

test('the list filters by prompt run status', function () {
    $done = ScheduledTaskRun::create([
        'scheduled_task_id' => ScheduledTask::factory()->create()->id,
        'prompt_run_id' => PromptRun::factory()->create(['status' => PromptRunStatus::Completed])->id,
    ]);
    ScheduledTaskRun::create([
        'scheduled_task_id' => ScheduledTask::factory()->create()->id,
        'prompt_run_id' => PromptRun::factory()->create(['status' => PromptRunStatus::Failed])->id,
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('scheduled-task-runs.index', ['status' => 'completed']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('runs.data', 1)
            ->where('runs.data.0.id', $done->id)
        );
});

test('the list filters by project through the run', function () {
    $alpha = Project::factory()->create(['name' => 'alpha']);
    $beta = Project::factory()->create(['name' => 'beta']);
    $inAlpha = ScheduledTaskRun::create([
        'scheduled_task_id' => ScheduledTask::factory()->create()->id,
        'prompt_run_id' => PromptRun::factory()->inContext(['project_id' => $alpha->id])->create()->id,
    ]);
    ScheduledTaskRun::create([
        'scheduled_task_id' => ScheduledTask::factory()->create()->id,
        'prompt_run_id' => PromptRun::factory()->inContext(['project_id' => $beta->id])->create()->id,
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('scheduled-task-runs.index', ['project' => $alpha->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('runs.data', 1)
            ->where('runs.data.0.id', $inAlpha->id)
        );
});

test('the list offers the filter options', function () {
    ScheduledTask::factory()->create(['name' => 'Napi']);

    $this->actingAs(User::factory()->create())
        ->get(route('scheduled-task-runs.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduledTasks.0.name', 'Napi')
            ->has('statuses', 4)
            ->has('sorts', 2)
            ->has('projects')
        );
});
