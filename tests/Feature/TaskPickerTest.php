<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

beforeEach(function () {
    $this->project = Project::factory()->create(['name' => 'alpha']);
    $this->user = User::factory()->create();
});

test('guests cannot use the task picker', function () {
    $this->getJson(route('projects.tasks.picker', 'alpha'))
        ->assertUnauthorized();
});

test('the picker returns the project tasks with a status label', function () {
    Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Bejelentkezés javítása']);

    $this->actingAs($this->user)
        ->getJson(route('projects.tasks.picker', 'alpha'))
        ->assertOk()
        ->assertJsonPath('tasks.0.title', 'Bejelentkezés javítása')
        ->assertJsonStructure(['tasks' => [['id', 'title', 'status', 'status_label']]]);
});

test('the picker filters by a free-text title match', function () {
    Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Export funkció']);
    Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Import funkció']);

    $response = $this->actingAs($this->user)
        ->getJson(route('projects.tasks.picker', ['alpha', 'q' => 'Export']))
        ->assertOk();

    expect($response->json('tasks'))->toHaveCount(1)
        ->and($response->json('tasks.0.title'))->toBe('Export funkció');
});

test('the picker excludes the given task', function () {
    $self = Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Önmaga']);
    Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Másik']);

    $response = $this->actingAs($this->user)
        ->getJson(route('projects.tasks.picker', ['alpha', 'exclude' => $self->id]))
        ->assertOk();

    $ids = collect($response->json('tasks'))->pluck('id');
    expect($ids)->not->toContain($self->id);
});

test('the picker only returns tasks from the given project', function () {
    $other = Project::factory()->create(['name' => 'beta']);
    Task::factory()->create(['project_id' => $other->id, 'title' => 'Idegen feladat']);
    Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Saját feladat']);

    $response = $this->actingAs($this->user)
        ->getJson(route('projects.tasks.picker', 'alpha'))
        ->assertOk();

    expect(collect($response->json('tasks'))->pluck('title')->all())
        ->toBe(['Saját feladat']);
});

test('the picker caps the result count at 20', function () {
    Task::factory()->count(25)->create(['project_id' => $this->project->id]);

    $response = $this->actingAs($this->user)
        ->getJson(route('projects.tasks.picker', 'alpha'))
        ->assertOk();

    expect($response->json('tasks'))->toHaveCount(20);
});
