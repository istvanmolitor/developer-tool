<?php

use App\Models\Project;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected from the assignment screen', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);

    $this->get(route('projects.sprints.assign', [$project, $sprint]))
        ->assertRedirect(route('login'));
});

test('the assignment screen lists every project task regardless of the sprint period', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create([
        'project_id' => $project->id,
        'start_date' => '2026-02-01',
        'end_date' => '2026-02-14',
    ]);

    // One in the period, one far outside it, one undated — all must appear.
    Task::factory()->create(['project_id' => $project->id, 'due_date' => '2026-02-05']);
    Task::factory()->create(['project_id' => $project->id, 'due_date' => '2026-09-01']);
    $assigned = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id, 'due_date' => null]);

    // A task of another project must not appear.
    Task::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.assign', [$project, $sprint]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Projects/Sprints/AssignTasks')
            ->has('tasks.data', 3)
            ->where('assigned_count', 1)
            ->where('matching_count', 3)
            ->where('tasks.data', fn ($rows) => collect($rows)
                ->firstWhere('id', $assigned->id)['in_sprint'] === true)
        );
});

test('toggling a task assigns it to and removes it from the sprint', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);
    $task = Task::factory()->create(['project_id' => $project->id]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('projects.sprints.assign.update', [$project, $sprint]), [
            'task_id' => $task->id,
            'assigned' => true,
        ])
        ->assertSessionHasNoErrors();

    expect($task->fresh()->sprint_id)->toBe($sprint->id);

    $this->actingAs($user)
        ->patch(route('projects.sprints.assign.update', [$project, $sprint]), [
            'task_id' => $task->id,
            'assigned' => false,
        ]);

    expect($task->fresh()->sprint_id)->toBeNull();
});

test('a task from another project cannot be assigned', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);
    $foreignTask = Task::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patch(route('projects.sprints.assign.update', [$project, $sprint]), [
            'task_id' => $foreignTask->id,
            'assigned' => true,
        ])
        ->assertSessionHasErrors('task_id');

    expect($foreignTask->fresh()->sprint_id)->toBeNull();
});

test('bulk assign adds every task matching the filter', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);

    $todoA = Task::factory()->create(['project_id' => $project->id, 'status' => 'todo']);
    $todoB = Task::factory()->create(['project_id' => $project->id, 'status' => 'todo']);
    $done = Task::factory()->create(['project_id' => $project->id, 'status' => 'done']);

    // Only the todo tasks match the status filter.
    $this->actingAs(User::factory()->create())
        ->post(route('projects.sprints.assign.bulk', [$project, $sprint]), [
            'action' => 'assign',
            'status' => 'todo',
        ])
        ->assertSessionHasNoErrors();

    expect($todoA->fresh()->sprint_id)->toBe($sprint->id);
    expect($todoB->fresh()->sprint_id)->toBe($sprint->id);
    expect($done->fresh()->sprint_id)->toBeNull();
});

test('bulk assign without a filter adds all project tasks', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);
    $tasks = Task::factory()->count(3)->create(['project_id' => $project->id]);

    $this->actingAs(User::factory()->create())
        ->post(route('projects.sprints.assign.bulk', [$project, $sprint]), ['action' => 'assign'])
        ->assertSessionHasNoErrors();

    foreach ($tasks as $task) {
        expect($task->fresh()->sprint_id)->toBe($sprint->id);
    }
});

test('bulk clear removes every task from the sprint', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);
    $tasks = Task::factory()->count(3)->create(['project_id' => $project->id, 'sprint_id' => $sprint->id]);

    $this->actingAs(User::factory()->create())
        ->post(route('projects.sprints.assign.bulk', [$project, $sprint]), ['action' => 'clear'])
        ->assertSessionHasNoErrors();

    foreach ($tasks as $task) {
        expect($task->fresh()->sprint_id)->toBeNull();
    }
});

test('the assignment search narrows the list by title', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Bejelentkezés oldal']);
    Task::factory()->create(['project_id' => $project->id, 'title' => 'Export funkció']);

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.assign', [$project, $sprint]).'?q=Export')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('tasks.data', 1)
            ->where('tasks.data.0.title', 'Export funkció')
        );
});
