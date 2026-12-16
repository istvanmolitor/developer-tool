<?php

use App\Enums\ProjectProvisionStatus;
use App\Enums\TaskType;
use App\Jobs\ProvisionProject;
use App\Mcp\Servers\ProjectServer;
use App\Mcp\Tools\CreateProjectTool;
use App\Models\Agent;
use App\Models\Project;
use App\Models\Setting;
use App\Models\Stack;
use App\Models\Task;
use App\Models\User;
use App\Services\ProjectDatabaseProvisioner;
use App\Services\ProjectService;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->projectsPath = sys_get_temp_dir().'/dev-tool-'.uniqid();
    mkdir($this->projectsPath, 0755, true);

    config(['developer-tool.projects_path' => $this->projectsPath]);

    // The legacy-analyst task must not actually dispatch a claude run in tests.
    Setting::setFlag('auto_start_tasks', false);
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->projectsPath));
});

/**
 * Stub the per-project database provisioner (it talks to a real MySQL server)
 * for the clone/provisioning tests.
 */
function fakeDatabases(): ProjectDatabaseProvisioner
{
    $databases = Mockery::mock(ProjectDatabaseProvisioner::class);
    $databases->shouldReceive('provision')->andReturn([
        'database' => 'proj_test', 'username' => 'proj_test', 'password' => 'secret',
        'host' => 'mysql', 'port' => '3306',
    ]);

    return $databases;
}

test('the store form requires a name, legacy url and stack in modernize mode', function (array $input, string $field) {
    Queue::fake();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.store'), $input)
        ->assertSessionHasErrors($field);

    expect(Project::count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'missing legacy url' => [['mode' => 'modernize', 'name' => 'reborn', 'stack_id' => null], 'legacy_git_url'],
    'missing stack' => [['mode' => 'modernize', 'name' => 'reborn', 'legacy_git_url' => 'https://github.com/acme/old.git'], 'stack_id'],
    'missing name' => [['mode' => 'modernize', 'legacy_git_url' => 'https://github.com/acme/old.git'], 'name'],
    'disallowed legacy url' => [['mode' => 'modernize', 'name' => 'reborn', 'legacy_git_url' => '--upload-pack=touch /tmp/pwned'], 'legacy_git_url'],
]);

test('the store form creates a pending modernize project and queues provisioning', function () {
    Queue::fake();

    $stack = Stack::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.store'), [
            'mode' => 'modernize',
            'name' => 'reborn',
            'legacy_git_url' => 'https://github.com/acme/old.git',
            'stack_id' => $stack->id,
        ])
        ->assertRedirect(route('projects.index'));

    $project = Project::sole();

    expect($project->name)->toBe('reborn')
        ->and($project->legacy_git_url)->toBe('https://github.com/acme/old.git')
        ->and($project->stack_id)->toBe($stack->id)
        ->and($project->provision_status)->toBe(ProjectProvisionStatus::Pending);

    Queue::assertPushed(ProvisionProject::class);
});

test('provisioning a modernize project clones the legacy into legacy/ and gitignores it', function () {
    Process::fake();

    $project = Project::factory()->create([
        'name' => 'reborn',
        'path' => $this->projectsPath.'/reborn',
        'git_url' => null,
        'legacy_git_url' => 'https://github.com/acme/old.git',
        'provision_status' => ProjectProvisionStatus::Pending,
    ]);

    (new ProvisionProject($project))->handle(app(ProjectService::class), fakeDatabases());

    // Shallow clone of the legacy repo into the project's legacy/ subfolder,
    // with the url after -- and only https/ssh allowed.
    Process::assertRan(fn (PendingProcess $process): bool => $process->command === [
        'git', 'clone', '--depth', '1', '--', 'https://github.com/acme/old.git', $this->projectsPath.'/reborn/legacy',
    ] && $process->environment === ['GIT_ALLOW_PROTOCOL' => 'https:ssh']);

    // Empty project root exists; legacy/ is gitignored; CLAUDE.md carries the
    // read-only legacy rule.
    expect(is_dir($this->projectsPath.'/reborn'))->toBeTrue()
        ->and(file_get_contents($this->projectsPath.'/reborn/.gitignore'))->toContain('legacy/')
        ->and(file_get_contents($this->projectsPath.'/reborn/CLAUDE.md'))->toContain('Legacy referencia')
        ->and($project->fresh()->provision_status)->toBe(ProjectProvisionStatus::Ready);
});

test('provisioning a modernize project creates the legacy-analyst documentation task', function () {
    Process::fake();

    $agent = Agent::factory()->create(['slug' => 'legacy-analyst', 'name' => 'Legacy elemző']);

    $project = Project::factory()->create([
        'name' => 'reborn',
        'path' => $this->projectsPath.'/reborn',
        'git_url' => null,
        'legacy_git_url' => 'https://github.com/acme/old.git',
        'provision_status' => ProjectProvisionStatus::Pending,
    ]);

    (new ProvisionProject($project))->handle(app(ProjectService::class), fakeDatabases());

    $task = Task::where('project_id', $project->id)->sole();

    expect($task->agent_id)->toBe($agent->id)
        ->and($task->type)->toBe(TaskType::Documentation)
        ->and($task->title)->toContain('Legacy')
        ->and($task->description)->toContain('docs/legacy/');
});

test('a missing legacy-analyst agent does not fail provisioning', function () {
    Process::fake();

    $project = Project::factory()->create([
        'name' => 'reborn',
        'path' => $this->projectsPath.'/reborn',
        'git_url' => null,
        'legacy_git_url' => 'https://github.com/acme/old.git',
        'provision_status' => ProjectProvisionStatus::Pending,
    ]);

    (new ProvisionProject($project))->handle(app(ProjectService::class), fakeDatabases());

    // Project is still Ready; the task is created but agentless (it just waits).
    $task = Task::where('project_id', $project->id)->sole();

    expect($project->fresh()->provision_status)->toBe(ProjectProvisionStatus::Ready)
        ->and($task->agent_id)->toBeNull();
});

test('create-project MCP tool accepts modernize mode with a stack by name', function () {
    Bus::fake();

    $stack = Stack::factory()->create(['name' => 'Laravel + Vue']);

    ProjectServer::tool(CreateProjectTool::class, [
        'mode' => 'modernize',
        'name' => 'reborn',
        'legacy_git_url' => 'https://github.com/acme/old.git',
        'stack' => 'Laravel + Vue',
    ])->assertOk()->assertSee('reborn');

    $project = Project::sole();

    expect($project->legacy_git_url)->toBe('https://github.com/acme/old.git')
        ->and($project->stack_id)->toBe($stack->id)
        ->and($project->provision_status)->toBe(ProjectProvisionStatus::Pending);

    Bus::assertDispatched(ProvisionProject::class);
});

test('create-project MCP tool rejects an unknown stack in modernize mode', function () {
    Bus::fake();

    ProjectServer::tool(CreateProjectTool::class, [
        'mode' => 'modernize',
        'name' => 'reborn',
        'legacy_git_url' => 'https://github.com/acme/old.git',
        'stack' => 'Nonexistent',
    ])->assertHasErrors();

    expect(Project::count())->toBe(0);
});
