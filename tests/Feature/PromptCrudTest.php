<?php

use App\Models\Agent;
use App\Models\Project;
use App\Models\Prompt;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskPromptBuilder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('guests are redirected from the prompt list', function () {
    $this->get(route('prompts.index'))->assertRedirect(route('login'));
});

test('the index lists the seeded prompts', function () {
    $this->actingAs($this->user)
        ->get(route('prompts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Prompts/Index')
            ->has('prompts', Prompt::count())
            ->has('prompts.0.slug')
            ->has('prompts.0.description')
        );
});

test('a prompt is edited by its slug', function () {
    $this->actingAs($this->user)
        ->get(route('prompts.edit', 'agent-kickoff'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Prompts/Edit')
            ->where('prompt.slug', 'agent-kickoff')
        );
});

test('saving a prompt stores the new text and keeps the slug', function () {
    $prompt = Prompt::query()->where('slug', 'agent-kickoff')->sole();

    $response = $this->actingAs($this->user)
        ->put(route('prompts.update', $prompt), [
            'slug' => 'valami-mas',
            'name' => 'Indító prompt',
            'description' => 'Akkor megy ki, ha nincs feladatszöveg.',
            'prompt' => 'Kezdj hozzá a munkához.',
        ]);

    $response->assertRedirect(route('prompts.index'));
    assertToast($response, 'Prompt mentve.');

    expect($prompt->fresh())
        ->slug->toBe('agent-kickoff')
        ->name->toBe('Indító prompt')
        ->prompt->toBe('Kezdj hozzá a munkához.');
});

test('a prompt cannot be saved empty', function () {
    $this->actingAs($this->user)
        ->put(route('prompts.update', 'agent-kickoff'), [
            'name' => '',
            'description' => '',
            'prompt' => '',
        ])
        ->assertSessionHasErrors(['name', 'prompt']);
});

test('the edited text is what the next run is given', function () {
    $prompt = Prompt::query()->where('slug', 'task-assignment')->sole();

    $this->actingAs($this->user)
        ->put(route('prompts.update', $prompt), [
            'name' => $prompt->name,
            'description' => $prompt->description,
            'prompt' => 'Új szöveg a(z) #{{ task_id }} feladathoz.{{ mail_closing }}',
        ])
        ->assertRedirect(route('prompts.index'));

    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->for(Agent::factory())->create();

    expect(app(TaskPromptBuilder::class)->build($project, $task))
        ->toBe("Új szöveg a(z) #{$task->id} feladathoz.");
});

test('prompts cannot be created or deleted through the UI', function () {
    $this->actingAs($this->user)
        ->post(route('prompts.index'), ['slug' => 'uj', 'name' => 'Új', 'prompt' => 'Szöveg'])
        ->assertStatus(405);

    $this->actingAs($this->user)
        ->delete(route('prompts.update', 'agent-kickoff'))
        ->assertStatus(405);
});
