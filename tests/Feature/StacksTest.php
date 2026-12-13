<?php

use App\Models\Project;
use App\Models\Stack;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected from the stacks index', function () {
    $this->get(route('stacks.index'))->assertRedirect(route('login'));
});

test('the stacks index lists every stack with its project count', function () {
    $stack = Stack::factory()->create(['name' => 'Laravel + Vue']);
    Project::factory()->count(2)->create(['stack_id' => $stack->id]);
    Stack::factory()->create(['name' => 'Django + React']);

    $this->actingAs(User::factory()->create())
        ->get(route('stacks.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Stacks/Index')
            ->has('stacks', 2)
            ->where('stacks.1.name', 'Laravel + Vue')
            ->where('stacks.1.projects_count', 2)
        );
});

test('a stack can be created', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('stacks.store'), [
            'name' => 'Go + HTMX',
            'backend' => 'Go (net/http)',
            'frontend' => 'HTMX + Templ',
            'database' => 'PostgreSQL',
            'testing' => 'go test',
            'infra' => 'Docker',
            'guidelines' => 'Kövesd a standard Go projektlayoutot.',
        ])
        ->assertRedirect(route('stacks.index'));

    $this->assertDatabaseHas('stacks', [
        'name' => 'Go + HTMX',
        'backend' => 'Go (net/http)',
        'database' => 'PostgreSQL',
    ]);
});

test('a stack name is required and must be unique', function () {
    Stack::factory()->create(['name' => 'Laravel + Vue']);

    $this->actingAs(User::factory()->create())
        ->post(route('stacks.store'), ['name' => ''])
        ->assertSessionHasErrors('name');

    $this->actingAs(User::factory()->create())
        ->post(route('stacks.store'), ['name' => 'Laravel + Vue'])
        ->assertSessionHasErrors('name');
});

test('a stack can be updated and keeps its own name', function () {
    $stack = Stack::factory()->create(['name' => 'Laravel + Vue']);

    $this->actingAs(User::factory()->create())
        ->put(route('stacks.update', $stack), [
            'name' => 'Laravel + Vue',
            'backend' => 'Laravel 12 / PHP 8.4',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('stacks.index'));

    expect($stack->fresh()->backend)->toBe('Laravel 12 / PHP 8.4');
});

test('deleting a stack detaches it from its projects without deleting them', function () {
    $stack = Stack::factory()->create();
    $project = Project::factory()->create(['stack_id' => $stack->id]);

    $this->actingAs(User::factory()->create())
        ->delete(route('stacks.destroy', $stack))
        ->assertRedirect(route('stacks.index'));

    $this->assertDatabaseMissing('stacks', ['id' => $stack->id]);
    // The project survives; only its stack assignment is cleared.
    expect($project->fresh())->not->toBeNull()
        ->and($project->fresh()->stack_id)->toBeNull();
});
