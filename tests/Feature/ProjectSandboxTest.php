<?php

use App\Enums\ProjectContainerStatus;
use App\Enums\PromptRunStatus;
use App\Jobs\StartProjectSandbox;
use App\Jobs\StopProjectSandbox;
use App\Jobs\StopSandboxContainer;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\User;
use App\Services\ClaudePromptRunner;
use App\Services\Sandbox\ProjectSandbox;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->stateDir = sys_get_temp_dir().'/sandbox-state-'.uniqid();
    $this->loginDir = sys_get_temp_dir().'/claude-login-'.uniqid();
    mkdir($this->loginDir, 0700, true);
    file_put_contents($this->loginDir.'/.credentials.json', '{"token":"shared"}');

    config([
        'developer-tool.sandbox.enabled' => true,
        'developer-tool.sandbox.state_path' => $this->stateDir,
        'developer-tool.sandbox.state_host_path' => '/host'.$this->stateDir,
        'developer-tool.sandbox.runner_image' => 'project-runner:latest',
        'developer-tool.sandbox.mcp_base_url' => 'http://host.docker.internal:80',
        'developer-tool.projects_path' => '/projects',
        'developer-tool.projects_host_path' => '/host/projects',
        'developer-tool.claude.config_dir' => $this->loginDir,
        'developer-tool.claude.config_volume' => 'developer-tool_claude-config',
        'developer-tool.claude.home' => '/home/sail',
    ]);
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->stateDir).' '.escapeshellarg($this->loginDir));
});

function sandboxProject(array $attributes = []): Project
{
    return Project::factory()->create(array_merge([
        'name' => 'alpha',
        'path' => '/projects/alpha',
    ], $attributes));
}

// --- Path translation (container vs host view) -----------------------------

test('it translates state and project paths between the container and host views', function () {
    $project = sandboxProject();
    $sandbox = app(ProjectSandbox::class);

    expect($sandbox->statePath($project))->toBe($this->stateDir.'/alpha');
    expect($sandbox->projectHostPath($project))->toBe('/host/projects/alpha');
});

// --- Provisioning + shared login mount --------------------------------------

test('provisioning writes a single-claude compose with host-path mounts and its own network', function () {
    $project = sandboxProject();
    $sandbox = app(ProjectSandbox::class);

    expect($sandbox->isProvisioned($project))->toBeFalse();

    $sandbox->provision($project);

    expect($sandbox->isProvisioned($project))->toBeTrue();

    $compose = file_get_contents($this->stateDir.'/alpha/docker-compose.yml');

    expect($compose)
        ->toContain('image: project-runner:latest')
        ->toContain('container_name: sandbox-alpha')
        // The project workspace is a HOST path, resolved by the host daemon.
        ->toContain('/host/projects/alpha:/workspace')
        // Its own bridge network — not the control plane's sail network.
        ->toContain('name: sandbox-alpha')
        ->toContain('working_dir: /workspace');
});

test('provisioning mounts the shared claude-config volume live instead of copying a login', function () {
    $project = sandboxProject();
    $sandbox = app(ProjectSandbox::class);

    $sandbox->provision($project);

    $compose = file_get_contents($this->stateDir.'/alpha/docker-compose.yml');

    // The login is the one shared volume (declared external), mounted at
    // /claude-config — not a per-project copy. One live, self-refreshing login.
    expect($compose)
        ->toContain('claude-config:/claude-config')
        ->toContain('CLAUDE_CONFIG_DIR: /claude-config')
        ->toContain('external: true')
        ->toContain('name: developer-tool_claude-config');

    // No per-project credential copy is written anywhere under the state dir.
    expect(is_dir($this->stateDir.'/alpha/claude'))->toBeFalse();
});

// --- Start / stop buttons (queued) -----------------------------------------

test('the start button queues the start job and marks the container starting', function () {
    Queue::fake();
    $project = sandboxProject();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.sandbox.start', $project))
        ->assertRedirect();

    Queue::assertPushed(StartProjectSandbox::class);
    expect($project->fresh()->container_status)->toBe(ProjectContainerStatus::Starting);
});

test('the stop button queues the stop job and marks the container stopping', function () {
    Queue::fake();
    $project = sandboxProject(['container_status' => 'running']);

    $this->actingAs(User::factory()->create())
        ->post(route('projects.sandbox.stop', $project))
        ->assertRedirect();

    Queue::assertPushed(StopProjectSandbox::class);
    expect($project->fresh()->container_status)->toBe(ProjectContainerStatus::Stopping);
});

test('the start button does nothing when the sandbox is disabled', function () {
    config(['developer-tool.sandbox.enabled' => false]);
    Queue::fake();
    $project = sandboxProject();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.sandbox.start', $project));

    Queue::assertNotPushed(StartProjectSandbox::class);
    expect($project->fresh()->container_status)->toBe(ProjectContainerStatus::Stopped);
});

test('deleting a project stops a non-stopped sandbox by name', function () {
    Queue::fake();
    $project = sandboxProject(['container_status' => 'running']);

    $this->actingAs(User::factory()->create())
        ->delete(route('projects.destroy', $project));

    Queue::assertPushed(StopSandboxContainer::class, fn ($job) => $job->projectName === 'alpha');
    $this->assertDatabaseMissing('projects', ['id' => $project->id]);
});

// --- Run path pre-check -----------------------------------------------------

test('a run auto-starts the sidecar and executes claude inside it', function () {
    Process::fake([
        // The claude -p exec inside the sidecar returns a JSON result.
        '*exec*' => Process::result(
            output: json_encode(['result' => 'hello from the sandbox', 'session_id' => 'sess-1', 'total_cost_usd' => 0.2]),
        ),
        // up / ps and any other docker call succeed.
        '*' => Process::result(output: ''),
    ]);

    $project = sandboxProject(['container_status' => 'stopped']);
    $run = PromptRun::factory()->inContext(['project_id' => $project->id])->create();

    $result = app(ClaudePromptRunner::class)->run($run);

    expect($result->status)->toBe(PromptRunStatus::Completed)
        ->and($result->output)->toBe('hello from the sandbox');

    // It brought the container up before running, and ran claude via docker exec.
    Process::assertRan(fn ($process) => in_array('up', (array) $process->command, true));
    Process::assertRan(fn ($process) => in_array('exec', (array) $process->command, true)
        && in_array('claude', (array) $process->command, true));

    // Every docker call points DOCKER_CONFIG at a sail-readable dir, so the
    // sail-uid queue worker (HOME=/root) can still discover the compose plugin.
    Process::assertRan(fn ($process) => in_array('compose', (array) $process->command, true)
        && ($process->environment['DOCKER_CONFIG'] ?? null) === '/home/sail/.docker');
});

test('a run fails cleanly when the sidecar cannot be started', function () {
    Process::fake([
        '*up*' => Process::result(output: '', errorOutput: 'no such image', exitCode: 1),
        '*' => Process::result(output: ''),
    ]);

    $project = sandboxProject(['container_status' => 'stopped']);
    $run = PromptRun::factory()->inContext(['project_id' => $project->id])->create();

    $result = app(ClaudePromptRunner::class)->run($run);

    expect($result->status)->toBe(PromptRunStatus::Failed)
        ->and($result->error_output)->toContain('nem sikerült elindítani');
});
