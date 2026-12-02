<?php

use App\Enums\TaskLinkType;
use App\Enums\TaskStatus;
use App\Exceptions\TaskLinkException;
use App\Models\Agent;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Task;
use App\Models\TaskLink;
use App\Models\User;
use App\Services\TaskLinkService;
use App\Services\TaskService;
use Illuminate\Support\Facades\Queue;

/**
 * Feladatok közötti kapcsolatok (Jira-szerű linkek) és a funkcionális
 * blokkolás: a blocks/depends_on kapcsolat visszatartja a blokkolt feladat
 * automatikus indítását, amíg a blokkoló el nem készül.
 */
beforeEach(function () {
    $this->projectsPath = sys_get_temp_dir().'/dev-tool-'.uniqid();
    mkdir($this->projectsPath.'/alpha', 0755, true);
    config(['developer-tool.projects_path' => $this->projectsPath]);

    $this->alpha = Project::factory()->create(['name' => 'alpha', 'path' => $this->projectsPath.'/alpha']);
    $this->links = app(TaskLinkService::class);
    $this->tasks = app(TaskService::class);

    Queue::fake();
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->projectsPath));
});

function linkTestTask(Project $project, array $attributes = []): Task
{
    return Task::factory()->create(array_merge([
        'project_id' => $project->id,
        'status' => TaskStatus::Todo,
    ], $attributes));
}

test('egy kapcsolat létrejön a forrás → cél irányban', function () {
    $a = linkTestTask($this->alpha);
    $b = linkTestTask($this->alpha);

    $link = $this->links->link($a, $b, TaskLinkType::Blocks);

    expect($link->source_task_id)->toBe($a->id)
        ->and($link->target_task_id)->toBe($b->id)
        ->and($link->type)->toBe(TaskLinkType::Blocks)
        ->and(TaskLink::count())->toBe(1);
});

test('egy feladat nem kapcsolható önmagához', function () {
    $a = linkTestTask($this->alpha);

    expect(fn () => $this->links->link($a, $a, TaskLinkType::Relates))
        ->toThrow(TaskLinkException::class);
});

test('különböző projekt feladatai nem kapcsolhatók össze', function () {
    mkdir($this->projectsPath.'/beta', 0755, true);
    $beta = Project::factory()->create(['name' => 'beta', 'path' => $this->projectsPath.'/beta']);

    $a = linkTestTask($this->alpha);
    $b = linkTestTask($beta);

    expect(fn () => $this->links->link($a, $b, TaskLinkType::Relates))
        ->toThrow(TaskLinkException::class);
});

test('ugyanaz a kapcsolat nem jön létre kétszer', function () {
    $a = linkTestTask($this->alpha);
    $b = linkTestTask($this->alpha);

    $this->links->link($a, $b, TaskLinkType::Relates);

    expect(fn () => $this->links->link($a, $b, TaskLinkType::Relates))
        ->toThrow(TaskLinkException::class)
        ->and(TaskLink::count())->toBe(1);
});

test('körkörös blokkoló függőség nem jöhet létre', function () {
    $a = linkTestTask($this->alpha);
    $b = linkTestTask($this->alpha);

    // a blokkolja b-t; b nem blokkolhatja vissza a-t (holtpont lenne).
    $this->links->link($a, $b, TaskLinkType::Blocks);

    expect(fn () => $this->links->link($b, $a, TaskLinkType::Blocks))
        ->toThrow(TaskLinkException::class);
});

test('a depends_on is körré zárhat egy blocks láncot', function () {
    $a = linkTestTask($this->alpha);
    $b = linkTestTask($this->alpha);

    // a blokkolja b-t → b vár a-ra. Ha a ráadásul függne b-től (a vár b-re),
    // az a→b→a holtpont lenne, ezért a depends_on sem jöhet létre.
    $this->links->link($a, $b, TaskLinkType::Blocks);

    expect(fn () => $this->links->link($a, $b, TaskLinkType::DependsOn))
        ->toThrow(TaskLinkException::class);
});

test('egy transzitív blocks lánc nem zárható körré', function () {
    $a = linkTestTask($this->alpha);
    $b = linkTestTask($this->alpha);
    $c = linkTestTask($this->alpha);

    // a → b → c (mindegyik blokkolja a következőt). c nem blokkolhatja a-t.
    $this->links->link($a, $b, TaskLinkType::Blocks);
    $this->links->link($b, $c, TaskLinkType::Blocks);

    expect(fn () => $this->links->link($c, $a, TaskLinkType::Blocks))
        ->toThrow(TaskLinkException::class);
});

test('blokkolt feladat auto_run mellett sem indul el, amíg a blokkoló nyitva van', function () {
    $agent = Agent::factory()->create();
    $blocker = linkTestTask($this->alpha, ['status' => TaskStatus::Todo]);
    $blocked = linkTestTask($this->alpha, [
        'agent_id' => $agent->id,
        'status' => TaskStatus::Todo,
        'auto_run' => false,
    ]);

    $this->links->link($blocker, $blocked, TaskLinkType::Blocks);

    // Az auto_run bekapcsolása átadás volna, de a függőségi kapu visszatartja.
    $this->tasks->update($blocked, ['auto_run' => true]);

    expect(PromptRun::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('a blokkoló befejezése feloldja és elindítja a rá váró auto_run feladatot', function () {
    $blockerAgent = Agent::factory()->create();
    $blockedAgent = Agent::factory()->create();

    $blocker = linkTestTask($this->alpha, ['agent_id' => $blockerAgent->id, 'status' => TaskStatus::InProgress]);
    $blocked = linkTestTask($this->alpha, [
        'agent_id' => $blockedAgent->id,
        'status' => TaskStatus::Todo,
        'auto_run' => true,
    ]);

    $this->links->link($blocker, $blocked, TaskLinkType::Blocks);

    // Amíg a blokkoló nyitva, a blokkolt nem indult el.
    expect(PromptRun::count())->toBe(0);

    // A blokkoló elkészül → a blokkolt feladat most automatikusan átadódik.
    $this->tasks->update($blocker, ['status' => TaskStatus::Done]);

    $blockedRuns = PromptRun::query()->get()
        ->filter(fn (PromptRun $run) => $run->agentContext->agent_id === $blockedAgent->id);

    expect($blockedRuns)->toHaveCount(1)
        ->and($blocked->refresh()->status)->toBe(TaskStatus::InProgress);
});

test('két befejezetlen blokkoló közül csak az egyik elkészülte még nem old fel', function () {
    $agent = Agent::factory()->create();
    $blockerOne = linkTestTask($this->alpha, ['status' => TaskStatus::Todo]);
    $blockerTwo = linkTestTask($this->alpha, ['status' => TaskStatus::Todo]);
    $blocked = linkTestTask($this->alpha, [
        'agent_id' => $agent->id,
        'status' => TaskStatus::Todo,
        'auto_run' => true,
    ]);

    $this->links->link($blockerOne, $blocked, TaskLinkType::Blocks);
    $this->links->link($blockerTwo, $blocked, TaskLinkType::Blocks);

    $this->tasks->update($blockerOne, ['status' => TaskStatus::Done]);

    // Még van nyitott blokkoló (blockerTwo), ezért a blokkolt nem indulhat el.
    expect($this->links->isBlocked($blocked->refresh()))->toBeTrue()
        ->and($blocked->refresh()->status)->toBe(TaskStatus::Todo);
});

test('a link létrehozója a bejelentkezett felhasználó', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $a = linkTestTask($this->alpha);
    $b = linkTestTask($this->alpha);

    $link = $this->links->link($a, $b, TaskLinkType::Relates);

    expect($link->created_by_user_id)->toBe($user->id)
        ->and($link->created_by_agent_id)->toBeNull();
});

test('a feladat törlésével a kapcsolatai is törlődnek', function () {
    $a = linkTestTask($this->alpha);
    $b = linkTestTask($this->alpha);

    $this->links->link($a, $b, TaskLinkType::Blocks);
    expect(TaskLink::count())->toBe(1);

    $a->delete();

    expect(TaskLink::count())->toBe(0);
});
