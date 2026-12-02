<?php

use App\Enums\TaskLinkType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Exceptions\TaskHandoffException;
use App\Jobs\RunClaudePrompt;
use App\Models\Agent;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Setting;
use App\Models\Task;
use App\Services\TaskLinkService;
use App\Services\TaskService;
use Illuminate\Support\Facades\Queue;

/**
 * A soros, egy-dolgozós task-feldolgozó viselkedése.
 *
 * A rendszer egyszerre egy feladatot fog (held_by): amíg van held task, FOGLALT,
 * és nem indít újat. A sor fontossági sorrendben, a blokkoltakat kihagyva adja a
 * feladatokat. Egy `done` átmenet (auto_run feladatnál) kötelezően másik,
 * jóváhagyó agentre adja át a feladatot — így nincs önhurok.
 */
beforeEach(function () {
    $this->projectsPath = sys_get_temp_dir().'/dev-tool-'.uniqid();
    mkdir($this->projectsPath.'/alpha', 0755, true);
    config(['developer-tool.projects_path' => $this->projectsPath]);

    $this->alpha = Project::factory()->create(['name' => 'alpha', 'path' => $this->projectsPath.'/alpha']);
    $this->service = app(TaskService::class);

    Queue::fake();
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->projectsPath));
});

/**
 * Egy azonnal sorképes feladat: todo, auto_run, agenttel, közepes prioritással.
 */
function eligibleTask(Project $project, Agent $agent, array $overrides = []): Task
{
    return Task::factory()->create(array_merge([
        'project_id' => $project->id,
        'agent_id' => $agent->id,
        'status' => TaskStatus::Todo,
        'auto_run' => true,
        'priority' => TaskPriority::Medium,
    ], $overrides));
}

function heldCount(): int
{
    return Task::query()->whereNotNull('held_by_agent_id')->count();
}

test('idle rendszerben a sor első jogosult feladata elindul és foglalt lesz', function () {
    $agent = Agent::factory()->create();
    $task = eligibleTask($this->alpha, $agent);

    expect($this->service->processQueue())->toBeTrue();

    $task->refresh();
    expect($task->status)->toBe(TaskStatus::InProgress)
        ->and($task->held_by_agent_id)->toBe($agent->id)
        ->and(PromptRun::count())->toBe(1);

    Queue::assertPushed(RunClaudePrompt::class, 1);
    expect(PromptRun::sole()->agentContext->task_id)->toBe($task->id);
});

test('foglalt rendszerben a feldolgozó nem indít újat', function () {
    $t1 = eligibleTask($this->alpha, Agent::factory()->create());
    $t2 = eligibleTask($this->alpha, Agent::factory()->create());

    expect($this->service->processQueue())->toBeTrue();   // t1 indul, foglal
    expect($this->service->processQueue())->toBeFalse();   // foglalt

    expect(PromptRun::count())->toBe(1)
        ->and(heldCount())->toBe(1)
        ->and($t2->refresh()->held_by_agent_id)->toBeNull()
        ->and($t2->status)->toBe(TaskStatus::Todo);
});

test('üres sornál a feldolgozó false', function () {
    expect($this->service->processQueue())->toBeFalse()
        ->and(PromptRun::count())->toBe(0);
});

test('agent nélküli feladat nem indul (kell felelős)', function () {
    Task::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => null,
        'status' => TaskStatus::Todo,
        'auto_run' => true,
    ]);

    expect($this->service->processQueue())->toBeFalse()
        ->and(PromptRun::count())->toBe(0);
});

test('nem auto_run feladat nem kerül a sorba', function () {
    eligibleTask($this->alpha, Agent::factory()->create(), ['auto_run' => false]);

    expect($this->service->processQueue())->toBeFalse();
});

test('draft és closed feladat nem sorképes', function () {
    $agent = Agent::factory()->create();
    eligibleTask($this->alpha, $agent, ['status' => TaskStatus::Draft]);
    eligibleTask($this->alpha, $agent, ['status' => TaskStatus::Closed]);

    expect($this->service->processQueue())->toBeFalse();
});

test('magasabb prioritás indul előbb', function () {
    $low = eligibleTask($this->alpha, Agent::factory()->create(), ['priority' => TaskPriority::Low, 'created_at' => now()->subDay()]);
    $high = eligibleTask($this->alpha, $highAgent = Agent::factory()->create(), ['priority' => TaskPriority::High]);

    $this->service->processQueue();

    expect($high->refresh()->held_by_agent_id)->toBe($highAgent->id)
        ->and($low->refresh()->held_by_agent_id)->toBeNull();
});

test('blokkolt feladat nem indul, a blokkoló feloldásával igen', function () {
    $blocker = eligibleTask($this->alpha, $blockerAgent = Agent::factory()->create(), ['created_at' => now()->subDay()]);
    $blocked = eligibleTask($this->alpha, $blockedAgent = Agent::factory()->create());

    // A blokkoló blokkolja a blokkoltat.
    app(TaskLinkService::class)->link($blocker, $blocked, TaskLinkType::Blocks);

    // Csak a blokkoló jogosult.
    $this->service->processQueue();
    expect($blocker->refresh()->held_by_agent_id)->toBe($blockerAgent->id)
        ->and($blocked->refresh()->held_by_agent_id)->toBeNull();

    // Blokkoló lezárva és elengedve → a blokkolt feloldódik és elindul.
    $blocker->update(['status' => TaskStatus::Closed, 'held_by_agent_id' => null]);
    $this->service->processQueue();
    expect($blocked->refresh()->held_by_agent_id)->toBe($blockedAgent->id);
});

test('auto_run feladat done-ra állítása másik jóváhagyó nélkül hibát dob', function () {
    $agent = Agent::factory()->create();
    $task = Task::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => $agent->id,
        'status' => TaskStatus::InProgress,
        'auto_run' => true,
    ]);

    // Jóváhagyó nélkül.
    expect(fn () => $this->service->update($task, ['status' => TaskStatus::Done]))
        ->toThrow(TaskHandoffException::class);

    // Önmagára sem.
    expect(fn () => $this->service->update($task->refresh(), ['status' => TaskStatus::Done, 'agent_id' => $agent->id]))
        ->toThrow(TaskHandoffException::class);

    expect($task->refresh()->status)->toBe(TaskStatus::InProgress);
});

test('auto_run feladat done + másik jóváhagyó rendben átmegy', function () {
    $worker = Agent::factory()->create();
    $approver = Agent::factory()->create();
    $task = eligibleTask($this->alpha, $worker, ['status' => TaskStatus::Todo]);

    $this->service->processQueue();   // diszpécseli → held=worker, in_progress, aktív (Pending) futás
    expect($task->refresh()->held_by_agent_id)->toBe($worker->id);

    // A dolgozó kész, és átadja a jóváhagyónak. A futás még aktív, így új nem indul.
    $this->service->update($task, ['status' => TaskStatus::Done, 'agent_id' => $approver->id]);

    $task->refresh();
    expect($task->status)->toBe(TaskStatus::Done)
        ->and($task->agent_id)->toBe($approver->id)
        ->and($task->held_by_agent_id)->toBe($worker->id);   // még held: a futás aktív
});

test('nem auto_run feladatnál a done nem követel jóváhagyót', function () {
    $agent = Agent::factory()->create();
    $task = Task::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => $agent->id,
        'status' => TaskStatus::InProgress,
        'auto_run' => false,
    ]);

    $this->service->update($task, ['status' => TaskStatus::Done]);

    expect($task->refresh()->status)->toBe(TaskStatus::Done);
});

test('a futás vége feloldja a foglalást és indítja a következőt', function () {
    $t1 = eligibleTask($this->alpha, Agent::factory()->create(), ['created_at' => now()->subDay()]);
    $t2 = eligibleTask($this->alpha, $a2 = Agent::factory()->create());

    $this->service->processQueue();            // t1 indul, foglal
    expect($t1->refresh()->held_by_agent_id)->not->toBeNull();

    // Az agent lezárta t1-et; a futás véget ér.
    $t1->update(['status' => TaskStatus::Closed]);
    $this->service->onRunFinished($t1);

    expect($t1->refresh()->held_by_agent_id)->toBeNull()
        ->and($t2->refresh()->held_by_agent_id)->toBe($a2->id)
        ->and(PromptRun::count())->toBe(2);
});

test('félbehagyott (in_progress) feladat a futás végén nem indul újra', function () {
    $task = eligibleTask($this->alpha, Agent::factory()->create());

    $this->service->processQueue();            // indul, in_progress + held
    expect($task->refresh()->status)->toBe(TaskStatus::InProgress);

    // A futás véget ér, az agent in_progress-ben hagyta (nem adta át, nem zárta le).
    $this->service->onRunFinished($task);

    $task->refresh();
    expect($task->held_by_agent_id)->toBeNull()
        ->and($task->status)->toBe(TaskStatus::InProgress)
        ->and(PromptRun::count())->toBe(1);   // nincs újraindítás
});

test('subtask létrehozása blokkolja a szülőt, örökli az auto_run-t és a gyerek indul', function () {
    $parent = Task::factory()->create([
        'project_id' => $this->alpha->id,
        'agent_id' => Agent::factory()->create()->id,
        'status' => TaskStatus::Todo,
        'auto_run' => true,
    ]);

    $child = $this->service->create($this->alpha, [
        'agent_id' => $childAgent = Agent::factory()->create()->id,
        'title' => 'Részfeladat',
        'status' => TaskStatus::Todo,
    ], $parent);

    // Örökli a szülő auto_run-ját.
    expect($child->auto_run)->toBeTrue();

    // Blokkoló link: a gyerek blokkolja a szülőt.
    expect($child->outgoingLinks()
        ->where('target_task_id', $parent->id)
        ->where('type', TaskLinkType::Blocks->value)
        ->exists())->toBeTrue();

    // A szülő blokkolt → nem indul; a gyerek sorképes → a create() processQueue-ja elindítja.
    expect($child->refresh()->held_by_agent_id)->toBe($childAgent)
        ->and($parent->refresh()->held_by_agent_id)->toBeNull();
});

test('a beragadt foglalás (held, de nincs aktív futás) feloldódik a feldolgozáskor', function () {
    $agent = Agent::factory()->create();

    // Held task prompt-futás nélkül — beragadt foglalás (kimaradt onRunFinished).
    $task = eligibleTask($this->alpha, $agent, [
        'status' => TaskStatus::InProgress,
        'held_by_agent_id' => $agent->id,
    ]);

    $this->service->processQueue();

    expect($task->refresh()->held_by_agent_id)->toBeNull();
});

test('aktív (pending) futással bíró held task NEM oldódik fel', function () {
    $agent = Agent::factory()->create();
    $task = eligibleTask($this->alpha, $agent);

    $this->service->processQueue();                 // diszpécseli → held + Pending futás
    expect($task->refresh()->held_by_agent_id)->toBe($agent->id);

    // Újabb kör: a held taskhoz tartozik aktív (Pending) futás → marad held.
    $this->service->processQueue();
    expect($task->refresh()->held_by_agent_id)->toBe($agent->id);
});

test('a tasks:process parancs elindítja a következő feladatot', function () {
    $agent = Agent::factory()->create();
    $task = eligibleTask($this->alpha, $agent);

    $this->artisan('tasks:process')->assertSuccessful();

    expect($task->refresh()->held_by_agent_id)->toBe($agent->id);
});

test('bekapcsolt auto_start_tasks mellett agenttel létrehozott feladat azonnal elindul', function () {
    Setting::setFlag('auto_start_tasks', true);
    $agent = Agent::factory()->create();

    $task = $this->service->create($this->alpha, [
        'agent_id' => $agent->id,
        'title' => 'Teendő',
        'status' => TaskStatus::Todo,
    ]);

    $task->refresh();
    expect($task->held_by_agent_id)->toBe($agent->id)
        ->and($task->status)->toBe(TaskStatus::InProgress)
        ->and(PromptRun::count())->toBe(1);
});

test('kikapcsolt auto_start_tasks mellett a create nem indít futást', function () {
    Setting::setFlag('auto_start_tasks', false);
    $agent = Agent::factory()->create();

    $this->service->create($this->alpha, [
        'agent_id' => $agent->id,
        'title' => 'Teendő',
        'status' => TaskStatus::Todo,
    ]);

    expect(PromptRun::count())->toBe(0);
});

test('getDefaultAutoRun az auto_start_tasks kapcsolót tükrözi', function () {
    Setting::setFlag('auto_start_tasks', true);
    expect($this->service->getDefaultAutoRun())->toBeTrue();

    Setting::setFlag('auto_start_tasks', false);
    expect($this->service->getDefaultAutoRun())->toBeFalse();
});
