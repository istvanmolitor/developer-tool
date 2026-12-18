<?php

use App\Models\Project;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected from the sprints index', function () {
    $project = Project::factory()->create();

    $this->get(route('projects.sprints.index', $project))
        ->assertRedirect(route('login'));
});

test('the sprints index lists the project sprints with their task counts', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id, 'name' => 'Sprint 1']);
    Task::factory()->count(2)->create(['project_id' => $project->id, 'sprint_id' => $sprint->id]);

    // A sprint of another project must not leak into this project's list.
    Sprint::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.index', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Projects/Sprints/Index')
            ->has('sprints', 1)
            ->where('sprints.0.name', 'Sprint 1')
            ->where('sprints.0.tasks_count', 2)
        );
});

test('a sprint can be created for a project', function () {
    $project = Project::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.sprints.store', $project), [
            'name' => 'Sprint 1',
            'goal' => 'Bejelentkezés',
            'status' => 'active',
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-14',
        ])
        ->assertRedirect(route('projects.sprints.index', $project));

    $this->assertDatabaseHas('sprints', [
        'project_id' => $project->id,
        'name' => 'Sprint 1',
        'status' => 'active',
    ]);
});

test('a sprint name is required', function () {
    $project = Project::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.sprints.store', $project), ['name' => ''])
        ->assertSessionHasErrors('name');
});

test('a sprint end date cannot precede its start date', function () {
    $project = Project::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.sprints.store', $project), [
            'name' => 'Sprint 1',
            'start_date' => '2026-01-14',
            'end_date' => '2026-01-01',
        ])
        ->assertSessionHasErrors('end_date');
});

test('a sprint can be updated', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id, 'name' => 'Sprint 1']);

    $this->actingAs(User::factory()->create())
        ->put(route('projects.sprints.update', [$project, $sprint]), [
            'name' => 'Sprint 1 — átnevezve',
            'status' => 'completed',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('projects.sprints.index', $project));

    expect($sprint->fresh()->name)->toBe('Sprint 1 — átnevezve');
    expect($sprint->fresh()->status->value)->toBe('completed');
});

test('deleting a sprint keeps its tasks but clears their sprint', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);
    $task = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id]);

    $this->actingAs(User::factory()->create())
        ->delete(route('projects.sprints.destroy', [$project, $sprint]))
        ->assertRedirect(route('projects.sprints.index', $project));

    $this->assertDatabaseMissing('sprints', ['id' => $sprint->id]);
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'sprint_id' => null]);
});

test('a task can be assigned a sprint of the same project', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);

    $this->actingAs(User::factory()->create())
        ->post(route('projects.tasks.store', $project), [
            'title' => 'Feladat sprinttel',
            'type' => 'development',
            'status' => 'todo',
            'priority' => 'medium',
            'sprint_id' => $sprint->id,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('projects.tasks.index', $project));

    $this->assertDatabaseHas('tasks', [
        'title' => 'Feladat sprinttel',
        'sprint_id' => $sprint->id,
    ]);
});

test('the edit page lists tasks in the sprint period plus the already-assigned ones', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create([
        'project_id' => $project->id,
        'start_date' => '2026-02-01',
        'end_date' => '2026-02-14',
    ]);

    $inPeriod = Task::factory()->create(['project_id' => $project->id, 'due_date' => '2026-02-05']);
    $assignedOutsidePeriod = Task::factory()->create([
        'project_id' => $project->id,
        'sprint_id' => $sprint->id,
        'due_date' => '2026-03-20',
    ]);
    // Outside the period and not assigned — must not appear.
    Task::factory()->create(['project_id' => $project->id, 'due_date' => '2026-05-01']);

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.edit', [$project, $sprint]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Projects/Sprints/Edit')
            ->has('tasks', 2)
            ->where('tasks', fn ($tasks) => collect($tasks)->pluck('id')->sort()->values()->all()
                === collect([$inPeriod->id, $assignedOutsidePeriod->id])->sort()->values()->all())
        );
});

test('undated tasks are selectable candidates regardless of the sprint period', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create([
        'project_id' => $project->id,
        'start_date' => '2026-02-01',
        'end_date' => '2026-02-14',
    ]);

    $undated = Task::factory()->create(['project_id' => $project->id, 'due_date' => null]);
    // Dated, but outside the period — still excluded.
    Task::factory()->create(['project_id' => $project->id, 'due_date' => '2026-09-01']);

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.edit', [$project, $sprint]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('tasks', 1)
            ->where('tasks.0.id', $undated->id)
        );
});

test('the edit page sends the sprint dates as Y-m-d so the date inputs can bind them', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create([
        'project_id' => $project->id,
        'start_date' => '2026-02-01',
        'end_date' => '2026-02-14',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.edit', [$project, $sprint]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sprint.start_date', '2026-02-01')
            ->where('sprint.end_date', '2026-02-14')
        );
});

test('saving the sprint assigns the checked tasks and clears the unchecked ones', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create([
        'project_id' => $project->id,
        'start_date' => '2026-02-01',
        'end_date' => '2026-02-14',
    ]);

    $toAssign = Task::factory()->create(['project_id' => $project->id, 'due_date' => '2026-02-05']);
    $toKeep = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id, 'due_date' => '2026-02-08']);
    $toRemove = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id, 'due_date' => '2026-02-10']);

    $this->actingAs(User::factory()->create())
        ->put(route('projects.sprints.update', [$project, $sprint]), [
            'name' => $sprint->name,
            'task_ids' => [$toAssign->id, $toKeep->id],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('projects.sprints.index', $project));

    expect($toAssign->fresh()->sprint_id)->toBe($sprint->id);
    expect($toKeep->fresh()->sprint_id)->toBe($sprint->id);
    expect($toRemove->fresh()->sprint_id)->toBeNull();
});

test('saving a sprint does not touch tasks of another sprint outside the period', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create([
        'project_id' => $project->id,
        'start_date' => '2026-02-01',
        'end_date' => '2026-02-14',
    ]);
    $otherSprint = Sprint::factory()->create(['project_id' => $project->id]);
    $otherTask = Task::factory()->create([
        'project_id' => $project->id,
        'sprint_id' => $otherSprint->id,
        'due_date' => '2026-06-01',
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('projects.sprints.update', [$project, $sprint]), [
            'name' => $sprint->name,
            'task_ids' => [],
        ])
        ->assertSessionHasNoErrors();

    expect($otherTask->fresh()->sprint_id)->toBe($otherSprint->id);
});

test('a task cannot be assigned a sprint from another project', function () {
    $project = Project::factory()->create();
    $otherSprint = Sprint::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.tasks.store', $project), [
            'title' => 'Feladat idegen sprinttel',
            'type' => 'development',
            'status' => 'todo',
            'priority' => 'medium',
            'sprint_id' => $otherSprint->id,
        ])
        ->assertSessionHasErrors('sprint_id');
});
