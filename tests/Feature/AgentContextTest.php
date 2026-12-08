<?php

use App\Models\Agent;
use App\Models\AgentContext;
use App\Models\McpToolCall;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Questionnaire;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot start a new context', function () {
    $context = AgentContext::factory()->create();

    $this->post(route('agent-contexts.store', $context))->assertRedirect(route('login'));

    expect(AgentContext::count())->toBe(1);
});

test('a new context starts from an existing one with a fresh session', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $agent = Agent::factory()->create();
    $context = AgentContext::factory()->create([
        'project_id' => $project->id,
        'agent_id' => $agent->id,
        'user_id' => $user->id,
        'session_id' => 'session-abc',
    ]);

    $response = $this->actingAs($user)
        ->post(route('agent-contexts.store', $context))
        ->assertRedirect();

    assertToast($response, 'Új beszélgetés indult.');

    expect(AgentContext::latest('id')->first())
        ->id->not->toBe($context->id)
        ->project_id->toBe($project->id)
        ->agent_id->toBe($agent->id)
        ->user_id->toBe($user->id)
        ->session_id->toBeNull();
});

test('the chat continues in the new context', function () {
    Queue::fake();
    $user = User::factory()->create();
    $project = Project::factory()->create(['path' => sys_get_temp_dir()]);
    $agent = Agent::factory()->create();
    $context = AgentContext::factory()->create([
        'project_id' => $project->id,
        'agent_id' => $agent->id,
        'user_id' => $user->id,
    ]);

    $this->actingAs($user)->post(route('agent-contexts.store', $context));
    $this->actingAs($user)->post(route('projects.runs.store', $project), ['prompt' => 'Új téma.', 'agent_id' => $agent->id]);

    expect(PromptRun::sole()->agent_context_id)->not->toBe($context->id);
});

test('guests cannot see the contexts', function () {
    $this->get(route('agent-contexts.index'))->assertRedirect(route('login'));
});

test('the index lists contexts with their run count, title and filter options', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create(['name' => 'alpha']);
    $agent = Agent::factory()->create(['name' => 'ann']);
    $context = AgentContext::factory()->create([
        'project_id' => $project->id,
        'agent_id' => $agent->id,
        'user_id' => $user->id,
    ]);
    PromptRun::factory()->create(['agent_context_id' => $context->id, 'prompt' => 'Első kérdés.']);
    PromptRun::factory()->create(['agent_context_id' => $context->id, 'prompt' => 'Második kérdés.']);

    $this->actingAs($user)
        ->get(route('agent-contexts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('AgentContexts/Index')
            ->has('contexts.data', 1)
            ->where('contexts.data.0.prompt_runs_count', 2)
            ->where('contexts.data.0.title', 'Első kérdés.')
            ->where('contexts.data.0.agent.name', 'ann')
            ->where('contexts.data.0.project.name', 'alpha')
            ->has('projects', 1)
            ->has('agents', 1)
            ->has('types', 2)
        );
});

test('the index filters contexts by type, project and agent', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $agent = Agent::factory()->create();
    $task = Task::factory()->create(['project_id' => $project->id]);

    $chat = AgentContext::factory()->create(['project_id' => $project->id, 'agent_id' => $agent->id]);
    PromptRun::factory()->create(['agent_context_id' => $chat->id, 'prompt' => 'chat-prompt']);

    $taskContext = AgentContext::factory()->create([
        'project_id' => $project->id,
        'agent_id' => $agent->id,
        'task_id' => $task->id,
    ]);
    PromptRun::factory()->create(['agent_context_id' => $taskContext->id, 'prompt' => 'task-prompt']);

    $this->actingAs($user)
        ->get(route('agent-contexts.index', ['type' => 'chat']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('contexts.data', 1)
            ->where('contexts.data.0.id', $chat->id)
        );

    $this->actingAs($user)
        ->get(route('agent-contexts.index', ['type' => 'task']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('contexts.data', 1)
            ->where('contexts.data.0.id', $taskContext->id)
        );
});

test('show renders the timeline of a context with its runs and nested calls', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create(['name' => 'alpha']);
    $agent = Agent::factory()->create(['name' => 'ann']);
    $context = AgentContext::factory()->create([
        'project_id' => $project->id,
        'agent_id' => $agent->id,
        'user_id' => $user->id,
    ]);

    $run = PromptRun::factory()->create(['agent_context_id' => $context->id, 'prompt' => 'Csinálj valamit.']);
    McpToolCall::create([
        'prompt_run_id' => $run->id,
        'server' => 'tasks',
        'tool' => 'get-task',
        'arguments' => ['task_id' => 7],
        'status' => 'ok',
        'result' => '{"ok":true}',
        'duration_ms' => 10,
    ]);

    $this->actingAs($user)
        ->get(route('agent-contexts.show', $context))
        ->assertInertia(fn (Assert $page) => $page
            ->component('AgentContexts/Show')
            ->where('context.id', $context->id)
            ->where('context.runs_count', 1)
            ->where('context.calls_count', 1)
            ->has('runs', 1)
            ->where('runs.0.prompt', 'Csinálj valamit.')
            ->has('runs.0.calls', 1)
            ->where('runs.0.calls.0.tool', 'get-task')
            // The timeline carries only the call's metadata; its arguments and
            // result are fetched per call on demand.
            ->missing('runs.0.calls.0.arguments')
            ->missing('runs.0.calls.0.result')
        );
});

test('show lists the questionnaires created in the context with their approval time', function () {
    $user = User::factory()->create();
    $context = AgentContext::factory()->create(['user_id' => $user->id]);

    $questionnaire = Questionnaire::factory()->answered()->create([
        'agent_context_id' => $context->id,
        'approved_at' => now(),
    ]);
    $questionnaire->questions()->create(['label' => 'Mi a cél?', 'position' => 0]);

    // A questionnaire from a different context must not show up here.
    Questionnaire::factory()->create();

    $this->actingAs($user)
        ->get(route('agent-contexts.show', $context))
        ->assertInertia(fn (Assert $page) => $page
            ->component('AgentContexts/Show')
            ->has('questionnaires', 1)
            ->where('questionnaires.0.id', $questionnaire->id)
            ->where('questionnaires.0.questions_count', 1)
            ->where('questionnaires.0.approved_at', fn (?string $value): bool => $value !== null)
        );
});
