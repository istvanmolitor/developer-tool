<?php

use App\Models\Project;
use App\Models\Stack;
use App\Models\User;
use App\Services\ProjectStackWriter;

beforeEach(function () {
    $this->projectsPath = sys_get_temp_dir().'/dev-tool-stack-'.uniqid();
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

test('assigning a stack to a project writes its fields into CLAUDE.md', function () {
    $stack = Stack::factory()->create([
        'name' => 'Go + HTMX',
        'backend' => 'Go (net/http)',
        'frontend' => 'HTMX',
        'database' => 'PostgreSQL',
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('projects.update', $this->project), [
            'name' => 'alpha',
            'path' => $this->project->path,
            'stack_id' => $stack->id,
        ])
        ->assertRedirect(route('projects.show', $this->project));

    expect($this->project->fresh()->stack_id)->toBe($stack->id);

    $contents = file_get_contents($this->claudeMd);
    expect($contents)
        ->toContain('developer-tool:stack:begin')
        ->toContain('Go + HTMX')
        ->toContain('Go (net/http)')
        ->toContain('PostgreSQL');
});

test('project-specific stack notes are written into CLAUDE.md', function () {
    $this->actingAs(User::factory()->create())
        ->put(route('projects.update', $this->project), [
            'name' => 'alpha',
            'path' => $this->project->path,
            'stack_notes' => 'Ez a projekt a régi API-t használja.',
        ])
        ->assertRedirect();

    expect(file_get_contents($this->claudeMd))
        ->toContain('Projekt-specifikus megjegyzések')
        ->toContain('Ez a projekt a régi API-t használja.');
});

test('removing the stack strips the managed block but keeps other CLAUDE.md content', function () {
    // A CLAUDE.md with unrelated content plus an assigned stack.
    file_put_contents($this->claudeMd, "# Saját jegyzet\n\nNe töröld.\n");
    $stack = Stack::factory()->create(['name' => 'Laravel + Vue']);

    app(ProjectStackWriter::class)->write(
        $this->project->fill(['stack_id' => $stack->id])->load('stack')
    );
    expect(file_get_contents($this->claudeMd))->toContain('developer-tool:stack:begin');

    // Unassign the stack and re-write.
    app(ProjectStackWriter::class)->write(
        $this->project->fill(['stack_id' => null])->setRelation('stack', null)
    );

    $contents = file_get_contents($this->claudeMd);
    expect($contents)
        ->not->toContain('developer-tool:stack:begin')
        // The user's own content is preserved.
        ->toContain('Ne töröld.');
});

test('writing the stack block twice is idempotent', function () {
    $stack = Stack::factory()->create(['name' => 'Laravel + Vue']);
    $this->project->setRelation('stack', $stack);

    $writer = app(ProjectStackWriter::class);
    $writer->write($this->project);
    $writer->write($this->project);

    $contents = file_get_contents($this->claudeMd);
    expect(substr_count($contents, 'developer-tool:stack:begin'))->toBe(1);
});

test('editing a stack rewrites the CLAUDE.md of its assigned projects', function () {
    $stack = Stack::factory()->create(['name' => 'Laravel + Vue', 'backend' => 'Laravel 11']);
    $this->project->update(['stack_id' => $stack->id]);
    app(ProjectStackWriter::class)->write($this->project->load('stack'));

    expect(file_get_contents($this->claudeMd))->toContain('Laravel 11');

    $this->actingAs(User::factory()->create())
        ->put(route('stacks.update', $stack), [
            'name' => 'Laravel + Vue',
            'backend' => 'Laravel 12',
        ])
        ->assertRedirect(route('stacks.index'));

    expect(file_get_contents($this->claudeMd))
        ->toContain('Laravel 12')
        ->not->toContain('Laravel 11');
});

test('a project can be created with a stack assigned', function () {
    mkdir($this->projectsPath.'/gamma', 0755, true);
    $stack = Stack::factory()->create(['name' => 'Laravel + Vue']);

    $this->actingAs(User::factory()->create())
        ->post(route('projects.store'), [
            'mode' => 'existing',
            'directory' => 'gamma',
            'stack_id' => $stack->id,
        ])
        ->assertRedirect(route('projects.index'));

    $this->assertDatabaseHas('projects', [
        'name' => 'gamma',
        'stack_id' => $stack->id,
    ]);
    expect(file_get_contents($this->projectsPath.'/gamma/CLAUDE.md'))
        ->toContain('Laravel + Vue');
});
