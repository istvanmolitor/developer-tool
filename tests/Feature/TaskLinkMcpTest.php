<?php

use App\Enums\TaskLinkType;
use App\Enums\TaskStatus;
use App\Mcp\Servers\TaskServer;
use App\Mcp\Tools\GetTaskTool;
use App\Mcp\Tools\LinkTasksTool;
use App\Mcp\Tools\UnlinkTasksTool;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskLink;

beforeEach(function () {
    $this->project = Project::factory()->create(['name' => 'alpha']);
    // Explicit, unfinished statuses: the factory randomises status, which would
    // make the blocking-gate assertions flaky.
    $this->a = Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Alap feladat', 'status' => TaskStatus::Todo]);
    $this->b = Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Függő feladat', 'status' => TaskStatus::Todo]);
});

test('link-tasks creates a link between two tasks', function () {
    TaskServer::tool(LinkTasksTool::class, [
        'source_task_id' => $this->a->id,
        'target_task_id' => $this->b->id,
        'type' => 'blocks',
    ])
        ->assertOk()
        ->assertSee('Alap feladat')
        ->assertSee('Függő feladat');

    $link = TaskLink::sole();
    expect($link->source_task_id)->toBe($this->a->id)
        ->and($link->target_task_id)->toBe($this->b->id)
        ->and($link->type)->toBe(TaskLinkType::Blocks);
});

test('link-tasks errors on an unknown task id', function () {
    TaskServer::tool(LinkTasksTool::class, [
        'source_task_id' => $this->a->id,
        'target_task_id' => 999999,
        'type' => 'relates',
    ])->assertHasErrors();

    expect(TaskLink::count())->toBe(0);
});

test('link-tasks errors when linking a task to itself', function () {
    TaskServer::tool(LinkTasksTool::class, [
        'source_task_id' => $this->a->id,
        'target_task_id' => $this->a->id,
        'type' => 'relates',
    ])->assertHasErrors();

    expect(TaskLink::count())->toBe(0);
});

test('link-tasks errors on an unknown link type', function () {
    TaskServer::tool(LinkTasksTool::class, [
        'source_task_id' => $this->a->id,
        'target_task_id' => $this->b->id,
        'type' => 'nonsense',
    ])->assertHasErrors();
});

test('unlink-tasks removes an existing link', function () {
    TaskLink::factory()->create([
        'source_task_id' => $this->a->id,
        'target_task_id' => $this->b->id,
        'type' => TaskLinkType::DependsOn,
    ]);

    TaskServer::tool(UnlinkTasksTool::class, [
        'source_task_id' => $this->a->id,
        'target_task_id' => $this->b->id,
        'type' => 'depends_on',
    ])->assertOk();

    expect(TaskLink::count())->toBe(0);
});

test('unlink-tasks errors when the link does not exist', function () {
    TaskServer::tool(UnlinkTasksTool::class, [
        'source_task_id' => $this->a->id,
        'target_task_id' => $this->b->id,
        'type' => 'blocks',
    ])->assertHasErrors();
});

test('get-task shows links, the blocked flag and the blockers', function () {
    // a blocks b, and b is the one being read — so b is blocked by the still-open a.
    TaskLink::factory()->create([
        'source_task_id' => $this->a->id,
        'target_task_id' => $this->b->id,
        'type' => TaskLinkType::Blocks,
    ]);

    TaskServer::tool(GetTaskTool::class, ['task_id' => $this->b->id])
        ->assertOk()
        ->assertSee('"blocked":true')
        ->assertSee('Alap feladat')          // the blocker appears in links + blockers
        ->assertSee('blokkolva ettől');       // inward label from b's perspective
});

test('get-task reports not blocked once the blocker is finished', function () {
    $done = Task::factory()->done()->create(['project_id' => $this->project->id]);

    TaskLink::factory()->create([
        'source_task_id' => $done->id,
        'target_task_id' => $this->b->id,
        'type' => TaskLinkType::Blocks,
    ]);

    TaskServer::tool(GetTaskTool::class, ['task_id' => $this->b->id])
        ->assertOk()
        ->assertSee('"blocked":false');
});
