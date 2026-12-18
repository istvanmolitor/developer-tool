<?php

use App\Mcp\Servers\AgentServer;
use App\Mcp\Tools\RunAgentTool;
use App\Models\Agent;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\User;
use App\Services\ClaudePromptRunner;
use App\Services\ProjectService;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->projectsPath = sys_get_temp_dir().'/dev-tool-'.uniqid();
    mkdir($this->projectsPath, 0755, true);

    config([
        'developer-tool.projects_path' => $this->projectsPath,
        'developer-tool.system_project' => 'system',
        // The fallback never needs a real sandbox in these tests.
        'developer-tool.sandbox.enabled' => false,
    ]);

    Queue::fake();
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->projectsPath));
});

test('systemProject creates the system project with its directory and CLAUDE.md', function () {
    $system = app(ProjectService::class)->systemProject();

    expect($system->is_system)->toBeTrue()
        ->and($system->name)->toBe('system')
        ->and($system->path)->toBe($this->projectsPath.'/system')
        ->and(is_dir($system->path))->toBeTrue()
        ->and(is_file($system->path.'/CLAUDE.md'))->toBeTrue();
});

test('systemProject is idempotent and never duplicates the row', function () {
    $service = app(ProjectService::class);

    $first = $service->systemProject();
    // A fresh service instance must find the existing row, not create a second.
    $second = app(ProjectService::class)->systemProject();

    expect($second->id)->toBe($first->id)
        ->and(Project::where('is_system', true)->count())->toBe(1);
});

test('the system project cannot be deleted', function () {
    $system = app(ProjectService::class)->systemProject();

    expect(fn () => $system->delete())->toThrow(RuntimeException::class);
    expect(Project::whereKey($system->id)->exists())->toBeTrue();
});

test('deleting the system project through the controller is blocked with a message', function () {
    $system = app(ProjectService::class)->systemProject();

    $this->actingAs(User::factory()->create())
        ->delete(route('projects.destroy', $system->name))
        ->assertRedirect();

    expect(Project::whereKey($system->id)->exists())->toBeTrue();
});

test('queueAgent with no project runs on the system project', function () {
    $agent = Agent::factory()->create(['name' => 'project-manager', 'description' => 'Vezet.']);

    $run = app(ClaudePromptRunner::class)->queueAgent(null, $agent, 'Hozz létre egy projektet.');

    $system = app(ProjectService::class)->systemProject();

    expect($run->agentContext->project_id)->toBe($system->id)
        ->and($run->agentContext->agent_id)->toBe($agent->id);
});

test('run-agent without a project queues the run on the system project', function () {
    $agent = Agent::factory()->create(['name' => 'project-manager', 'description' => 'Vezet.']);

    AgentServer::tool(RunAgentTool::class, [
        'agent' => 'project-manager',
        'prompt' => 'Hozz létre egy projektet.',
    ])->assertOk()->assertSee('system');

    $system = app(ProjectService::class)->systemProject();

    expect(PromptRun::sole()->agentContext->project_id)->toBe($system->id);
});

test('a mailbox needs only an agent to read, not a project', function () {
    $mailbox = Mailbox::factory()->create([
        'agent_id' => Agent::factory()->create()->id,
        'project_id' => null,
    ]);

    expect($mailbox->canAgentRead())->toBeTrue();
});
