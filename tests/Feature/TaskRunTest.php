<?php

use App\Enums\PromptRunStatus;
use App\Enums\TaskStatus;
use App\Jobs\RunClaudePrompt;
use App\Models\Agent;
use App\Models\AgentContext;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Task;
use App\Models\User;
use App\Repositories\Contracts\SettingRepository;
use App\Services\ClaudePromptRunner;
use App\Services\TaskService;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->projectsPath = sys_get_temp_dir().'/dev-tool-'.uniqid();
    mkdir($this->projectsPath.'/alpha', 0755, true);

    config(['developer-tool.projects_path' => $this->projectsPath]);

    $this->alpha = Project::factory()->create(['name' => 'alpha', 'path' => $this->projectsPath.'/alpha']);
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->projectsPath));
});

test('running a task queues a run as its assigned agent with the task as prompt', function () {
    Queue::fake();

    $agent = Agent::factory()->create(['name' => 'backend-developer']);
    $task = Task::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => $agent->id,
        'status' => TaskStatus::Todo,
        'title' => 'Készíts REST végpontot',
        'description' => 'A projektek listázásához.',
    ]);

    $this->actingAs(User::factory()->create())
        ->post(route('projects.tasks.run', ['project' => 'alpha', 'task' => $task->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($task->refresh()->status)->toBe(TaskStatus::InProgress);

    $run = PromptRun::sole();
    expect($run->agentContext->agent_id)->toBe($agent->id)
        ->and($run->agentContext->project_id)->toBe($this->alpha->id)
        ->and($run->status)->toBe(PromptRunStatus::Pending)
        ->and($run->prompt)->toContain("#{$task->id}")
        ->and($run->prompt)->toContain('alpha')
        // The prompt no longer embeds the task's title/description — the agent reads
        // the full context through get-task instead.
        ->and($run->prompt)->toContain('get-task')
        ->and($run->prompt)->not->toContain('Készíts REST végpontot');

    Queue::assertPushed(RunClaudePrompt::class, fn (RunClaudePrompt $job) => $job->promptRun->is($run));
});

test('running a task without an assigned agent queues nothing', function () {
    Queue::fake();

    $task = Task::factory()->create(['project_id' => $this->alpha->id, 'agent_id' => null]);

    $this->actingAs(User::factory()->create())
        ->post(route('projects.tasks.run', ['project' => 'alpha', 'task' => $task->id]))
        ->assertRedirect();

    expect(PromptRun::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('a task of another project cannot be run through this project', function () {
    Queue::fake();

    $other = Project::factory()->create(['name' => 'beta']);
    $task = Task::factory()->create(['project_id' => $other->id, 'agent_id' => Agent::factory()->create()->id]);

    $this->actingAs(User::factory()->create())
        ->post(route('projects.tasks.run', ['project' => 'alpha', 'task' => $task->id]))
        ->assertNotFound();

    Queue::assertNothingPushed();
});

test('running a task requires authentication', function () {
    $task = Task::factory()->create(['project_id' => $this->alpha->id, 'agent_id' => Agent::factory()->create()->id]);

    $this->post(route('projects.tasks.run', ['project' => 'alpha', 'task' => $task->id]))
        ->assertRedirect(route('login'));
});

test('a task runs in a context of its own, apart from the user chat with the same agent', function () {
    Queue::fake();

    $user = User::factory()->create();
    $agent = Agent::factory()->create();
    $task = Task::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => $agent->id,
        'status' => TaskStatus::Todo,
    ]);

    // The user's own chat with the agent on the same project.
    $chat = AgentContext::current($this->alpha, $agent, $user);

    $this->actingAs($user)
        ->post(route('projects.tasks.run', ['project' => 'alpha', 'task' => $task->id]))
        ->assertRedirect();

    $context = PromptRun::sole()->agentContext;

    // A Play a feladatot a végrehajtási sorba teszi, és a feldolgozó
    // rendszer-indítással (felhasználó nélkül) futtatja — a task-kontextus nem
    // a kattintó felhasználóhoz kötődik, hanem a saját, chattől külön
    // kontextusában fut.
    expect($context->id)->not->toBe($chat->id)
        ->and($context->task_id)->toBe($task->id)
        ->and($context->agent_id)->toBe($agent->id)
        ->and($context->project_id)->toBe($this->alpha->id)
        ->and($context->user_id)->toBeNull();

    // The chat goes on in its own context, never in the task's.
    expect(AgentContext::current($this->alpha, $agent, $user)->id)->toBe($chat->id);
});

test('running the same task again continues its context, another agent gets a fresh one', function () {
    Queue::fake();

    $agent = Agent::factory()->create();
    $task = Task::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => $agent->id,
        'status' => TaskStatus::Todo,
    ]);

    $first = app(TaskService::class)->run($task);
    $second = app(TaskService::class)->run($task->refresh());

    expect($second->agent_context_id)->toBe($first->agent_context_id);

    // Handed on to another agent, the task starts that agent off with a clean session.
    $other = Agent::factory()->create();
    $task->forceFill(['agent_id' => $other->id])->save();

    $third = app(TaskService::class)->run($task->refresh());

    expect($third->agent_context_id)->not->toBe($first->agent_context_id)
        ->and($third->agentContext->task_id)->toBe($task->id)
        ->and($third->agentContext->agent_id)->toBe($other->id);
});

test('a Claude használati limitbe futó futás újrapróbálkozik: a feladat foglalása megmarad, a sor nem lép tovább', function () {
    Process::fake([
        '*' => Process::result(output: "You've hit your 5-hour limit · resets 7:50pm (UTC)", exitCode: 1),
    ]);
    Queue::fake();

    $agent = Agent::factory()->create();
    $task = Task::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => $agent->id,
        'status' => TaskStatus::InProgress,
        'auto_run' => true,
        'held_by_agent_id' => $agent->id,   // épp ez a feladat fut
    ]);
    $run = PromptRun::factory()
        ->inContext(['project_id' => $this->alpha->id, 'agent_id' => $agent->id, 'task_id' => $task->id])
        ->create();

    (new RunClaudePrompt($run))->handle(app(ClaudePromptRunner::class), app(SettingRepository::class));

    // A limit átmeneti: a futás nem failed, hanem visszakerül pending-be és újra sorba áll.
    expect($run->fresh()->status)->toBe(PromptRunStatus::Pending)
        ->and($run->fresh()->finished_at)->toBeNull();
    Queue::assertPushed(RunClaudePrompt::class, fn (RunClaudePrompt $job) => $job->promptRun->is($run));

    // A feladat foglalása MEGMARAD → a soros feldolgozó nem indít másik feladatot a falba.
    expect($task->fresh()->held_by_agent_id)->toBe($agent->id)
        ->and($task->fresh()->status)->toBe(TaskStatus::InProgress);
});

test('valódi (nem limit) hibánál a foglalás feloldódik és a sor továbbléphet', function () {
    Process::fake([
        '*' => Process::result(output: '', errorOutput: 'boom', exitCode: 1),
    ]);
    Queue::fake();

    $agent = Agent::factory()->create();
    $task = Task::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => $agent->id,
        'status' => TaskStatus::InProgress,
        'auto_run' => true,
        'held_by_agent_id' => $agent->id,
    ]);
    $run = PromptRun::factory()
        ->inContext(['project_id' => $this->alpha->id, 'agent_id' => $agent->id, 'task_id' => $task->id])
        ->create();

    (new RunClaudePrompt($run))->handle(app(ClaudePromptRunner::class), app(SettingRepository::class));

    // Valódi hiba: a futás failed marad, a foglalás feloldódik (a sor továbbléphet).
    expect($run->fresh()->status)->toBe(PromptRunStatus::Failed);
    expect($task->fresh()->held_by_agent_id)->toBeNull();
});
