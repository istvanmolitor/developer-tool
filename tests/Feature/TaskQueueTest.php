<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('guests cannot reach the task queue', function () {
    auth()->logout();

    $this->get(route('tasks.queue'))->assertRedirect(route('login'));
});

test('the queue lists todo and done tasks oldest first across projects', function () {
    $alpha = Project::factory()->create(['name' => 'alpha']);
    $beta = Project::factory()->create(['name' => 'beta']);

    // Azonos prioritás, hogy a végrehajtási sorban a created_at tiebreak döntsön.
    Task::factory()->create([
        'project_id' => $beta->id,
        'title' => 'Újabb',
        'status' => TaskStatus::Todo,
        'auto_run' => true,
        'priority' => TaskPriority::Medium,
        'created_at' => now()->subHour(),
    ]);
    Task::factory()->create([
        'project_id' => $alpha->id,
        'title' => 'Legrégebbi',
        'status' => TaskStatus::Done,
        'auto_run' => true,
        'priority' => TaskPriority::Medium,
        'created_at' => now()->subDay(),
    ]);

    $this->get(route('tasks.queue'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Tasks/Queue')
            ->has('tasks.data', 2)
            ->where('tasks.data.0.title', 'Legrégebbi')
            ->where('tasks.data.1.title', 'Újabb'),
        );
});

test('the queue paginates at 20 open tasks per page', function () {
    $project = Project::factory()->create(['name' => 'alpha']);
    Task::factory()->count(25)->create([
        'project_id' => $project->id,
        'status' => TaskStatus::Todo,
        'auto_run' => true,
    ]);

    $this->get(route('tasks.queue'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('tasks.data', 20)
            ->where('tasks.current_page', 1)
            ->where('tasks.last_page', 2)
            ->where('tasks.total', 25),
        );

    $this->get(route('tasks.queue', ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('tasks.data', 5)
            ->where('tasks.current_page', 2),
        );
});

test('only todo and done tasks appear in the queue', function () {
    $project = Project::factory()->create(['name' => 'alpha']);

    // Azonos prioritás, hogy a sorrendet a created_at döntse el.
    Task::factory()->create(['project_id' => $project->id, 'auto_run' => true, 'status' => TaskStatus::Todo, 'priority' => TaskPriority::Medium, 'title' => 'Teendő', 'created_at' => now()->subHour()]);
    Task::factory()->create(['project_id' => $project->id, 'auto_run' => true, 'status' => TaskStatus::Done, 'priority' => TaskPriority::Medium, 'title' => 'Kész']);
    Task::factory()->create(['project_id' => $project->id, 'auto_run' => true, 'status' => TaskStatus::Draft]);
    Task::factory()->create(['project_id' => $project->id, 'auto_run' => true, 'status' => TaskStatus::InProgress]);
    Task::factory()->create(['project_id' => $project->id, 'auto_run' => true, 'status' => TaskStatus::Closed]);

    $this->get(route('tasks.queue'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('tasks.data', 2)
            ->where('tasks.data.0.title', 'Teendő')
            ->where('tasks.data.1.title', 'Kész'),
        );
});

test('tasks without auto_run are left out of the queue', function () {
    $project = Project::factory()->create(['name' => 'alpha']);

    Task::factory()->create(['project_id' => $project->id, 'status' => TaskStatus::Todo, 'auto_run' => true, 'title' => 'Automatikus']);
    Task::factory()->create(['project_id' => $project->id, 'status' => TaskStatus::Todo, 'auto_run' => false]);
    Task::factory()->create(['project_id' => $project->id, 'status' => TaskStatus::Done, 'auto_run' => false]);

    $this->get(route('tasks.queue'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('tasks.data', 1)
            ->where('tasks.data.0.title', 'Automatikus'),
        );
});
