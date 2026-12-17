<?php

use App\Enums\ProjectAppRunStatus;
use App\Jobs\StartProjectApp;
use App\Jobs\StopProjectApp;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectAppPortAllocator;
use App\Services\ProjectRunConventionWriter;
use App\Services\ProjectRunEnvironmentProvisioner;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->projectsPath = sys_get_temp_dir().'/dev-tool-run-'.uniqid();
    mkdir($this->projectsPath, 0755, true);

    config([
        'developer-tool.run.enabled' => true,
        'developer-tool.run.port_range' => [8100, 8103],
        'developer-tool.run.shared_network' => 'developer-tool_sail',
        'developer-tool.run.agent' => 'devops',
        'developer-tool.run.script' => 'run.sh',
        'developer-tool.projects_path' => $this->projectsPath,
    ]);
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->projectsPath));
});

/**
 * A project whose directory actually exists on disk under the temp projects dir.
 */
function runProject(string $path, array $attributes = []): Project
{
    mkdir($path, 0755, true);

    return Project::factory()->create(array_merge([
        'name' => basename($path),
        'path' => $path,
    ], $attributes));
}

// --- Port allocation --------------------------------------------------------

test('it allocates the lowest free port in range and is idempotent', function () {
    $project = runProject($this->projectsPath.'/alpha');
    $allocator = app(ProjectAppPortAllocator::class);

    expect($allocator->allocate($project))->toBe(8100)
        ->and($project->fresh()->app_port)->toBe(8100)
        // A second call keeps the already-assigned port.
        ->and($allocator->allocate($project->fresh()))->toBe(8100);
});

test('it skips ports already taken by other projects', function () {
    runProject($this->projectsPath.'/a', ['app_port' => 8100]);
    runProject($this->projectsPath.'/b', ['app_port' => 8101]);
    $project = runProject($this->projectsPath.'/c');

    expect(app(ProjectAppPortAllocator::class)->allocate($project))->toBe(8102);
});

test('it throws when the port range is exhausted', function () {
    foreach (['a' => 8100, 'b' => 8101, 'c' => 8102, 'd' => 8103] as $name => $port) {
        runProject($this->projectsPath.'/'.$name, ['app_port' => $port]);
    }
    $project = runProject($this->projectsPath.'/e');

    app(ProjectAppPortAllocator::class)->allocate($project);
})->throws(RuntimeException::class);

// --- Run convention block ----------------------------------------------------

test('it writes a run-convention block with the port and script, idempotently', function () {
    $project = runProject($this->projectsPath.'/alpha', ['app_port' => 8100]);
    $writer = app(ProjectRunConventionWriter::class);

    $writer->write($project);
    $writer->write($project); // twice → still one block

    $claude = file_get_contents($project->path.'/CLAUDE.md');

    expect(substr_count($claude, '<!-- developer-tool:run:begin -->'))->toBe(1)
        ->and($claude)->toContain('http://localhost:8100')
        ->and($claude)->toContain('./run.sh up')
        ->and($claude)->toContain('${DT_PROJECT_PATH:-.}');
});

test('it writes no block when the project has no allocated port', function () {
    $project = runProject($this->projectsPath.'/alpha');

    app(ProjectRunConventionWriter::class)->write($project);

    expect(file_exists($project->path.'/CLAUDE.md'))->toBeFalse();
});

test('it removes the block when the run feature is disabled', function () {
    $project = runProject($this->projectsPath.'/alpha', ['app_port' => 8100]);
    $writer = app(ProjectRunConventionWriter::class);
    $writer->write($project);

    config(['developer-tool.run.enabled' => false]);
    $writer->write($project);

    $claude = file_get_contents($project->path.'/CLAUDE.md');
    expect($claude)->not->toContain('developer-tool:run:begin');
});

// --- Orchestration (port + convention + one DevOps task) --------------------

test('provisioning allocates a port, writes the convention and opens exactly one DevOps task', function () {
    $project = runProject($this->projectsPath.'/alpha');
    $provisioner = app(ProjectRunEnvironmentProvisioner::class);

    $provisioner->provision($project);
    $provisioner->provision($project->fresh()); // idempotent

    $fresh = $project->fresh();

    expect($fresh->app_port)->toBe(8100)
        ->and(file_get_contents($fresh->path.'/CLAUDE.md'))->toContain('developer-tool:run:begin')
        ->and($fresh->tasks()->where('title', ProjectRunEnvironmentProvisioner::TASK_TITLE)->count())->toBe(1);
});

test('provisioning writes APP_PORT into an existing .env', function () {
    $project = runProject($this->projectsPath.'/alpha');
    file_put_contents($project->path.'/.env', "APP_NAME=Demo\nAPP_PORT=1\n");

    app(ProjectRunEnvironmentProvisioner::class)->provision($project);

    $env = file_get_contents($project->path.'/.env');
    expect($env)->toContain('APP_PORT=8100')
        ->and($env)->toContain('APP_NAME=Demo')
        ->and(substr_count($env, 'APP_PORT='))->toBe(1);
});

test('provisioning is a no-op when the feature is off', function () {
    config(['developer-tool.run.enabled' => false]);
    $project = runProject($this->projectsPath.'/alpha');

    app(ProjectRunEnvironmentProvisioner::class)->provision($project);

    expect($project->fresh()->app_port)->toBeNull()
        ->and($project->tasks()->count())->toBe(0);
});

// --- Controller run / stop ---------------------------------------------------

test('starting the app dispatches the job and marks it starting when runnable', function () {
    Queue::fake();
    $project = runProject($this->projectsPath.'/alpha', ['app_port' => 8100]);
    file_put_contents($project->path.'/run.sh', "#!/usr/bin/env bash\n");

    $this->actingAs(User::factory()->create())
        ->post(route('projects.app.start', $project))
        ->assertRedirect();

    Queue::assertPushed(StartProjectApp::class);
    expect($project->fresh()->app_run_status)->toBe(ProjectAppRunStatus::Starting);
});

test('starting the app does nothing when there is no run script yet', function () {
    Queue::fake();
    $project = runProject($this->projectsPath.'/alpha', ['app_port' => 8100]);

    $this->actingAs(User::factory()->create())
        ->post(route('projects.app.start', $project));

    Queue::assertNotPushed(StartProjectApp::class);
    expect($project->fresh()->app_run_status)->toBe(ProjectAppRunStatus::Stopped);
});

test('stopping the app dispatches the stop job and marks it stopping', function () {
    Queue::fake();
    $project = runProject($this->projectsPath.'/alpha', [
        'app_port' => 8100,
        'app_run_status' => ProjectAppRunStatus::Running,
    ]);

    $this->actingAs(User::factory()->create())
        ->post(route('projects.app.stop', $project))
        ->assertRedirect();

    Queue::assertPushed(StopProjectApp::class);
    expect($project->fresh()->app_run_status)->toBe(ProjectAppRunStatus::Stopping);
});
