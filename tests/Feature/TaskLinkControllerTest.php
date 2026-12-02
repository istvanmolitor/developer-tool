<?php

use App\Enums\TaskLinkType;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskLink;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->project = Project::factory()->create(['name' => 'alpha']);
    $this->a = Task::factory()->create(['project_id' => $this->project->id]);
    $this->b = Task::factory()->create(['project_id' => $this->project->id]);
});

test('guests cannot link tasks', function () {
    $this->post(route('projects.tasks.links.store', ['alpha', $this->a]), [
        'target_task_id' => $this->b->id,
        'type' => 'blocks',
    ])->assertRedirect(route('login'));

    expect(TaskLink::count())->toBe(0);
});

test('a user can link two tasks', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('projects.tasks.show', ['alpha', $this->a]))
        ->post(route('projects.tasks.links.store', ['alpha', $this->a]), [
            'target_task_id' => $this->b->id,
            'type' => 'blocks',
        ])
        ->assertRedirect(route('projects.tasks.show', ['alpha', $this->a]))
        ->assertSessionHasNoErrors();

    $link = TaskLink::sole();
    expect($link->source_task_id)->toBe($this->a->id)
        ->and($link->target_task_id)->toBe($this->b->id)
        ->and($link->type)->toBe(TaskLinkType::Blocks)
        ->and($link->created_by_user_id)->toBe($user->id);
});

test('linking is rejected for a task in another project', function () {
    $other = Project::factory()->create(['name' => 'beta']);
    $foreign = Task::factory()->create(['project_id' => $other->id]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('projects.tasks.show', ['alpha', $this->a]))
        ->post(route('projects.tasks.links.store', ['alpha', $this->a]), [
            'target_task_id' => $foreign->id,
            'type' => 'relates',
        ])
        ->assertRedirect(route('projects.tasks.show', ['alpha', $this->a]));

    expect(TaskLink::count())->toBe(0);
});

test('a user can remove a link', function () {
    $user = User::factory()->create();
    $link = TaskLink::factory()->create([
        'source_task_id' => $this->a->id,
        'target_task_id' => $this->b->id,
        'type' => TaskLinkType::Relates,
    ]);

    $this->actingAs($user)
        ->from(route('projects.tasks.show', ['alpha', $this->a]))
        ->delete(route('projects.tasks.links.destroy', ['alpha', $this->a, $link]))
        ->assertRedirect(route('projects.tasks.show', ['alpha', $this->a]));

    expect(TaskLink::count())->toBe(0);
});

test('a link not belonging to the task cannot be removed through it', function () {
    $user = User::factory()->create();
    $c = Task::factory()->create(['project_id' => $this->project->id]);

    // Link between b and c; try to delete it via task a's URL.
    $link = TaskLink::factory()->create([
        'source_task_id' => $this->b->id,
        'target_task_id' => $c->id,
        'type' => TaskLinkType::Relates,
    ]);

    $this->actingAs($user)
        ->delete(route('projects.tasks.links.destroy', ['alpha', $this->a, $link]))
        ->assertNotFound();

    expect(TaskLink::count())->toBe(1);
});

test('the task show page carries the links payload', function () {
    $user = User::factory()->create();
    TaskLink::factory()->create([
        'source_task_id' => $this->a->id,
        'target_task_id' => $this->b->id,
        'type' => TaskLinkType::Blocks,
    ]);

    $this->actingAs($user)
        ->get(route('projects.tasks.show', ['alpha', $this->a]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Projects/Tasks/Show')
            ->has('links.outgoing', 1)
            ->has('link_types')
        );
});
