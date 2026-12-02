<?php

use App\Enums\PromptRunStatus;
use App\Jobs\RunClaudePrompt;
use App\Models\Agent;
use App\Models\AgentContext;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->projectsPath = sys_get_temp_dir().'/dev-tool-'.uniqid();
    mkdir($this->projectsPath.'/alpha', 0755, true);

    config(['developer-tool.projects_path' => $this->projectsPath]);

    $this->alpha = Project::factory()->create(['name' => 'alpha', 'path' => $this->projectsPath.'/alpha']);
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->projectsPath));
});

test('the project chat shows the project messages and the user conversations per agent', function () {
    $user = User::factory()->create();
    $agent = Agent::factory()->create();

    $plain = AgentContext::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => null,
        'user_id' => $user->id,
        'session_id' => 'plain-session',
    ]);
    $withAgent = AgentContext::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => $agent->id,
        'user_id' => $user->id,
    ]);

    PromptRun::factory()->create(['agent_context_id' => $plain->id, 'prompt' => 'Első']);
    PromptRun::factory()->create(['agent_context_id' => $withAgent->id, 'prompt' => 'Második']);

    // Another user's conversation on the same project must not leak in.
    AgentContext::factory()->create([
        'project_id' => $this->alpha->id,
        'user_id' => User::factory()->create()->id,
    ]);

    $this->actingAs($user)
        ->get(route('projects.prompts', 'alpha'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Projects/Prompts')
            ->where('project.name', 'alpha')
            ->has('agents', 1)
            ->has('runs', 2)
            ->has('contexts', 2)
        );
});

test('submitting a prompt queues a claude run', function () {
    Queue::fake();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('projects.runs.store', 'alpha'), ['prompt' => 'Add a README file.'])
        ->assertRedirect();

    $run = PromptRun::sole();
    expect($run->agentContext->project_id)->toBe($this->alpha->id)
        ->and($run->agentContext->user_id)->toBe($user->id)
        ->and($run->prompt)->toBe('Add a README file.')
        ->and($run->status)->toBe(PromptRunStatus::Pending);

    Queue::assertPushed(RunClaudePrompt::class, fn (RunClaudePrompt $job) => $job->promptRun->is($run));
});

test('submitting a prompt with an agent queues the run as that agent', function () {
    Queue::fake();

    $user = User::factory()->create();
    $agent = Agent::factory()->create();

    $this->actingAs($user)
        ->post(route('projects.runs.store', 'alpha'), [
            'prompt' => 'Refactor the service layer.',
            'agent_id' => $agent->id,
        ])
        ->assertRedirect();

    $run = PromptRun::sole();
    expect($run->agentContext->agent_id)->toBe($agent->id)
        ->and($run->prompt)->toBe('Refactor the service layer.')
        ->and($run->status)->toBe(PromptRunStatus::Pending);

    Queue::assertPushed(RunClaudePrompt::class, fn (RunClaudePrompt $job) => $job->promptRun->is($run));
});

test('the agent must exist', function () {
    Queue::fake();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.runs.store', 'alpha'), ['prompt' => 'Hello there.', 'agent_id' => 999999])
        ->assertSessionHasErrors('agent_id');

    Queue::assertNothingPushed();
});

test('a prompt is not required when an agent is selected', function () {
    Queue::fake();

    $agent = Agent::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.runs.store', 'alpha'), ['agent_id' => $agent->id])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(PromptRun::sole()->agentContext->agent_id)->toBe($agent->id);
});

test('the prompt is required', function () {
    Queue::fake();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.runs.store', 'alpha'), ['prompt' => ''])
        ->assertSessionHasErrors('prompt');

    Queue::assertNothingPushed();
});

test('a prompt cannot be submitted for an unknown project', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('projects.runs.store', 'ghost'), ['prompt' => 'Hello'])
        ->assertNotFound();
});

test('a chat continues the latest context of the project, agent and user', function () {
    Queue::fake();
    $user = User::factory()->create();
    $agent = Agent::factory()->create();
    $context = AgentContext::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => $agent->id,
        'user_id' => $user->id,
        'session_id' => 'session-abc',
    ]);

    $this->actingAs($user)
        ->post(route('projects.runs.store', 'alpha'), ['prompt' => 'Folytasd.', 'agent_id' => $agent->id])
        ->assertRedirect();

    expect(PromptRun::sole()->agent_context_id)->toBe($context->id);
});

test('a chat of another user or agent starts a context of its own', function () {
    Queue::fake();
    $user = User::factory()->create();
    $agent = Agent::factory()->create();
    $otherUsersContext = AgentContext::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => $agent->id,
        'user_id' => User::factory()->create()->id,
    ]);

    $this->actingAs($user)
        ->post(route('projects.runs.store', 'alpha'), ['prompt' => 'Szia.', 'agent_id' => $agent->id])
        ->assertRedirect();

    expect(PromptRun::sole()->agentContext)
        ->id->not->toBe($otherUsersContext->id)
        ->user_id->toBe($user->id)
        ->agent_id->toBe($agent->id)
        ->project_id->toBe($this->alpha->id);
});

test('a chat can continue a chosen earlier context of the user', function () {
    Queue::fake();
    $user = User::factory()->create();
    $earlier = AgentContext::factory()->create(['project_id' => $this->alpha->id, 'user_id' => $user->id]);
    AgentContext::factory()->create(['project_id' => $this->alpha->id, 'user_id' => $user->id]);

    $this->actingAs($user)
        ->post(route('projects.runs.store', 'alpha'), ['prompt' => 'Folytasd.', 'agent_context_id' => $earlier->id])
        ->assertRedirect();

    expect(PromptRun::sole()->agent_context_id)->toBe($earlier->id);
});

test('a chat cannot continue another user\'s or another project\'s context', function () {
    Queue::fake();
    $user = User::factory()->create();
    $otherUsersContext = AgentContext::factory()->create([
        'project_id' => $this->alpha->id,
        'user_id' => User::factory()->create()->id,
    ]);
    $otherProjectsContext = AgentContext::factory()->create(['user_id' => $user->id]);

    foreach ([$otherUsersContext, $otherProjectsContext] as $context) {
        $this->actingAs($user)
            ->post(route('projects.runs.store', 'alpha'), ['prompt' => 'Szia.', 'agent_context_id' => $context->id])
            ->assertNotFound();
    }

    expect(PromptRun::count())->toBe(0);
});

test('the prompt page lists every run, newest first', function () {
    $user = User::factory()->create();
    $context = AgentContext::factory()->create(['project_id' => $this->alpha->id]);

    $pending = PromptRun::factory()->create(['agent_context_id' => $context->id]);
    $finished = PromptRun::factory()->completed()->create(['agent_context_id' => $context->id]);

    $this->actingAs($user)
        ->get(route('prompt-runs.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('PromptRuns/Index')
            ->has('runs.data', 2)
            ->where('runs.data.0.id', $finished->id)
            ->where('runs.data.1.id', $pending->id)
            ->where('filters.sort', 'newest')
        );
});

test('the prompt list can be sorted oldest first', function () {
    $context = AgentContext::factory()->create(['project_id' => $this->alpha->id]);
    $first = PromptRun::factory()->create(['agent_context_id' => $context->id]);
    PromptRun::factory()->create(['agent_context_id' => $context->id]);

    $this->actingAs(User::factory()->create())
        ->get(route('prompt-runs.index', ['sort' => 'oldest']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('runs.data.0.id', $first->id)
            ->where('filters.sort', 'oldest')
        );
});

test('an unknown sort falls back to the default', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('prompt-runs.index', ['sort' => 'nonsense']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.sort', 'newest'));
});

test('the prompt list can be filtered by status', function () {
    $context = AgentContext::factory()->create(['project_id' => $this->alpha->id]);
    PromptRun::factory()->create(['agent_context_id' => $context->id]);
    $finished = PromptRun::factory()->completed()->create(['agent_context_id' => $context->id]);

    $this->actingAs(User::factory()->create())
        ->get(route('prompt-runs.index', ['status' => PromptRunStatus::Completed->value]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('runs.data', 1)
            ->where('runs.data.0.id', $finished->id)
        );
});

test('the prompt list can be filtered by project and agent', function () {
    $agent = Agent::factory()->create();
    $otherProject = Project::factory()->create();

    $wanted = PromptRun::factory()
        ->inContext(['project_id' => $this->alpha->id, 'agent_id' => $agent->id])
        ->create();
    PromptRun::factory()->inContext(['project_id' => $this->alpha->id, 'agent_id' => null])->create();
    PromptRun::factory()->inContext(['project_id' => $otherProject->id, 'agent_id' => $agent->id])->create();

    $this->actingAs(User::factory()->create())
        ->get(route('prompt-runs.index', ['project' => $this->alpha->id, 'agent' => $agent->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('runs.data', 1)
            ->where('runs.data.0.id', $wanted->id)
            // The list shows the agent's profile picture next to its name.
            ->where('runs.data.0.agent.name', $agent->name)
            ->has('runs.data.0.agent.avatar_url')
        );
});

test('the prompt list can be searched by prompt text', function () {
    $context = AgentContext::factory()->create(['project_id' => $this->alpha->id]);
    $wanted = PromptRun::factory()->create([
        'agent_context_id' => $context->id,
        'prompt' => 'Írj README fájlt a projekthez.',
    ]);
    PromptRun::factory()->create([
        'agent_context_id' => $context->id,
        'prompt' => 'Javítsd a teszteket.',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('prompt-runs.index', ['q' => 'readme']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('runs.data', 1)
            ->where('runs.data.0.id', $wanted->id)
        );
});

test('the prompt list is paginated', function () {
    $context = AgentContext::factory()->create(['project_id' => $this->alpha->id]);
    PromptRun::factory()->count(21)->create(['agent_context_id' => $context->id]);

    $this->actingAs(User::factory()->create())
        ->get(route('prompt-runs.index', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('runs.data', 1)
            ->where('runs.total', 21)
            ->where('runs.current_page', 2)
        );
});

test('a run started from a task carries its task, a chat does not', function () {
    $task = Task::factory()->for($this->alpha)->create(['title' => 'README írása']);

    $ofTask = PromptRun::factory()
        ->inContext(['project_id' => $this->alpha->id, 'task_id' => $task->id])
        ->create();
    $chat = PromptRun::factory()->inContext(['project_id' => $this->alpha->id])->create();

    $this->actingAs(User::factory()->create())
        ->get(route('prompt-runs.index', ['sort' => 'oldest']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('runs.data.0.id', $ofTask->id)
            ->where('runs.data.0.task.id', $task->id)
            ->where('runs.data.0.task.title', 'README írása')
            ->where('runs.data.1.id', $chat->id)
            ->where('runs.data.1.task', null)
        );
});

test('the run page shows the run output', function () {
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id])->create([
        'output' => 'Kész a README.',
        'error_output' => 'figyelmeztetés',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('prompt-runs.show', $run))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('PromptRuns/Show')
            ->where('run.id', $run->id)
            ->where('run.output', 'Kész a README.')
            ->where('run.error_output', 'figyelmeztetés')
            ->has('mcpCalls', 0)
        );
});

test('guests cannot read a run page', function () {
    $run = PromptRun::factory()->inContext(['project_id' => $this->alpha->id])->create();

    $this->get(route('prompt-runs.show', $run))->assertRedirect(route('login'));
});

test('a pending run nothing has picked up is flagged stale', function () {
    config(['developer-tool.run_stale_after' => 30]);

    $this->travel(-5)->minutes();
    $stuck = PromptRun::factory()->create(['status' => PromptRunStatus::Pending]);
    $this->travelBack();

    $fresh = PromptRun::factory()->create(['status' => PromptRunStatus::Pending]);

    expect($stuck->stale)->toBeTrue();
    expect($fresh->stale)->toBeFalse();
});

test('a running run is flagged stale only once it outlives the claude timeout', function () {
    config(['developer-tool.claude.timeout' => 1800]);

    $working = PromptRun::factory()->create([
        'status' => PromptRunStatus::Running,
        'started_at' => now()->subMinute(),
    ]);
    $stuck = PromptRun::factory()->create([
        'status' => PromptRunStatus::Running,
        'started_at' => now()->subMinutes(40),
    ]);

    expect($working->stale)->toBeFalse();
    expect($stuck->stale)->toBeTrue();
});

test('a finished run is never stale and the flag is serialized for the frontend', function () {
    $this->travel(-5)->minutes();
    $done = PromptRun::factory()->completed()->create();
    $this->travelBack();

    expect($done->stale)->toBeFalse();
    expect($done->toArray())->toHaveKey('stale', false);
});
