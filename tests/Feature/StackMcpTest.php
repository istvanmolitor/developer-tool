<?php

use App\Mcp\Servers\StackServer;
use App\Mcp\Tools\AssignStackTool;
use App\Mcp\Tools\CreateStackTool;
use App\Mcp\Tools\GetStackTool;
use App\Mcp\Tools\ListStacksTool;
use App\Mcp\Tools\UpdateStackTool;
use App\Models\Project;
use App\Models\Stack;
use App\Services\ProjectStackWriter;

beforeEach(function () {
    $this->projectsPath = sys_get_temp_dir().'/dev-tool-stack-mcp-'.uniqid();
    mkdir($this->projectsPath.'/alpha', 0755, true);
    config(['developer-tool.projects_path' => $this->projectsPath]);

    $this->project = Project::factory()->create([
        'name' => 'alpha',
        'path' => $this->projectsPath.'/alpha',
    ]);
    $this->claudeMd = $this->projectsPath.'/alpha/CLAUDE.md';
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->projectsPath));
});

test('the server registers all stack tools', function () {
    StackServer::tool(ListStacksTool::class);
    StackServer::tool(GetStackTool::class);
    StackServer::tool(CreateStackTool::class);
    StackServer::tool(UpdateStackTool::class);
    StackServer::tool(AssignStackTool::class);
})->throwsNoExceptions();

test('list-stacks returns the stacks with their project counts', function () {
    $stack = Stack::factory()->create(['name' => 'Laravel + Vue']);
    $this->project->update(['stack_id' => $stack->id]);

    StackServer::tool(ListStacksTool::class)
        ->assertOk()
        ->assertSee('Laravel + Vue')
        ->assertSee('projects_count');
});

test('get-stack returns the full stack and its assigned projects', function () {
    $stack = Stack::factory()->create(['name' => 'Go + HTMX', 'backend' => 'Go (net/http)']);
    $this->project->update(['stack_id' => $stack->id]);

    StackServer::tool(GetStackTool::class, ['stack' => 'Go + HTMX'])
        ->assertOk()
        ->assertSee('Go (net/http)')
        ->assertSee('alpha');
});

test('get-stack errors for an unknown stack', function () {
    StackServer::tool(GetStackTool::class, ['stack' => 'nope'])->assertHasErrors();
});

test('create-stack creates a stack', function () {
    StackServer::tool(CreateStackTool::class, [
        'name' => 'Django + React',
        'backend' => 'Django 5',
        'frontend' => 'React 19',
    ])->assertOk()->assertSee('Django + React');

    $stack = Stack::query()->where('name', 'Django + React')->sole();
    expect($stack->backend)->toBe('Django 5')
        ->and($stack->frontend)->toBe('React 19');
});

test('create-stack rejects a duplicate name', function () {
    Stack::factory()->create(['name' => 'Laravel + Vue']);

    StackServer::tool(CreateStackTool::class, ['name' => 'Laravel + Vue'])->assertHasErrors();

    expect(Stack::query()->where('name', 'Laravel + Vue')->count())->toBe(1);
});

test('update-stack partially updates and rewrites the assigned project CLAUDE.md', function () {
    $stack = Stack::factory()->create(['name' => 'Laravel + Vue', 'backend' => 'Laravel 11']);
    $this->project->update(['stack_id' => $stack->id]);
    app(ProjectStackWriter::class)->write($this->project->load('stack'));
    expect(file_get_contents($this->claudeMd))->toContain('Laravel 11');

    StackServer::tool(UpdateStackTool::class, [
        'stack' => 'Laravel + Vue',
        'backend' => 'Laravel 12',
    ])->assertOk();

    expect($stack->fresh()->backend)->toBe('Laravel 12')
        // frontend untouched by the partial update
        ->and($stack->fresh()->frontend)->toBe('Inertia 3 + Vue');

    expect(file_get_contents($this->claudeMd))
        ->toContain('Laravel 12')
        ->not->toContain('Laravel 11');
});

test('update-stack clears a layer when given an empty value', function () {
    $stack = Stack::factory()->create(['name' => 'Laravel + Vue', 'infra' => 'Docker']);

    StackServer::tool(UpdateStackTool::class, [
        'stack' => $stack->id,
        'infra' => '',
    ])->assertOk();

    expect($stack->fresh()->infra)->toBeNull();
});

test('update-stack errors for an unknown stack', function () {
    StackServer::tool(UpdateStackTool::class, ['stack' => 'nope', 'backend' => 'x'])->assertHasErrors();
});

test('assign-stack sets the project stack and writes its CLAUDE.md', function () {
    $stack = Stack::factory()->create(['name' => 'Go + HTMX', 'backend' => 'Go (net/http)']);

    StackServer::tool(AssignStackTool::class, [
        'project' => 'alpha',
        'stack' => 'Go + HTMX',
        'notes' => 'A régi API-t használja.',
    ])->assertOk()->assertSee('Go + HTMX');

    expect($this->project->fresh()->stack_id)->toBe($stack->id);
    expect(file_get_contents($this->claudeMd))
        ->toContain('Go + HTMX')
        ->toContain('Go (net/http)')
        ->toContain('A régi API-t használja.');
});

test('assign-stack with an empty stack removes the assignment and its block', function () {
    $stack = Stack::factory()->create(['name' => 'Laravel + Vue']);
    $this->project->update(['stack_id' => $stack->id]);
    app(ProjectStackWriter::class)->write($this->project->load('stack'));
    expect(file_get_contents($this->claudeMd))->toContain('developer-tool:stack:begin');

    StackServer::tool(AssignStackTool::class, [
        'project' => 'alpha',
        'stack' => '',
    ])->assertOk();

    expect($this->project->fresh()->stack_id)->toBeNull();
    expect(file_get_contents($this->claudeMd))->not->toContain('developer-tool:stack:begin');
});

test('assign-stack errors for an unknown project or stack', function (array $arguments) {
    Stack::factory()->create(['name' => 'Laravel + Vue']);

    StackServer::tool(AssignStackTool::class, $arguments)->assertHasErrors();
})->with([
    'unknown project' => [['project' => 'ghost', 'stack' => 'Laravel + Vue']],
    'unknown stack' => [['project' => 'alpha', 'stack' => 'ghost-stack']],
]);
