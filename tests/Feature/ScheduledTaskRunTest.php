<?php

use App\Jobs\RunClaudePrompt;
use App\Models\Agent;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\ScheduledTask;
use App\Models\ScheduledTaskRun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * A due task: daily at 06:00, last run before today's occurrence, evaluated just
 * after 06:00 Budapest time.
 */
function dueScheduledTask(array $overrides = []): ScheduledTask
{
    return ScheduledTask::factory()->create([
        'agent_id' => Agent::factory(),
        'project_id' => Project::factory(),
        'cron_expression' => '0 6 * * *',
        'prompt' => 'Fuss le most.',
        'last_run_at' => Carbon::create(2026, 12, 1, 6, 0, 0, 'Europe/Budapest'),
        ...$overrides,
    ]);
}

test('a due scheduled task queues one prompt run for its agent and project', function () {
    Queue::fake();
    Carbon::setTestNow(Carbon::create(2026, 12, 2, 6, 5, 0, 'Europe/Budapest'));

    $task = dueScheduledTask();

    $this->artisan('scheduled-tasks:run')->assertSuccessful();

    $run = PromptRun::sole();

    expect($run->agentContext)
        ->agent_id->toBe($task->agent_id)
        ->project_id->toBe($task->project_id)
        ->and($run->prompt)->toBe('Fuss le most.')
        ->and($task->fresh()->last_run_at)->not->toBeNull();

    Queue::assertPushed(RunClaudePrompt::class, fn (RunClaudePrompt $job) => $job->promptRun->is($run));
});

test('a scheduled task does not fire twice for the same occurrence', function () {
    Queue::fake();
    Carbon::setTestNow(Carbon::create(2026, 12, 2, 6, 5, 0, 'Europe/Budapest'));

    dueScheduledTask();

    $this->artisan('scheduled-tasks:run')->assertSuccessful();
    $this->artisan('scheduled-tasks:run')->assertSuccessful();

    expect(PromptRun::count())->toBe(1);
});

test('firing a scheduled task writes a run log linking the task and the prompt run', function () {
    Queue::fake();
    Carbon::setTestNow(Carbon::create(2026, 12, 2, 6, 5, 0, 'Europe/Budapest'));

    $task = dueScheduledTask();

    $this->artisan('scheduled-tasks:run')->assertSuccessful();

    $run = PromptRun::sole();
    $log = ScheduledTaskRun::sole();

    expect($log->scheduled_task_id)->toBe($task->id)
        ->and($log->prompt_run_id)->toBe($run->id)
        ->and($log->created_at)->not->toBeNull();
});

test('the run log gets one row per occurrence, not per tick', function () {
    Queue::fake();
    Carbon::setTestNow(Carbon::create(2026, 12, 2, 6, 5, 0, 'Europe/Budapest'));

    dueScheduledTask();

    $this->artisan('scheduled-tasks:run')->assertSuccessful();
    $this->artisan('scheduled-tasks:run')->assertSuccessful();

    expect(ScheduledTaskRun::count())->toBe(1);
});

test('deleting a scheduled task removes its run log', function () {
    $task = ScheduledTask::factory()->create();
    ScheduledTaskRun::create([
        'scheduled_task_id' => $task->id,
        'prompt_run_id' => PromptRun::factory()->create()->id,
    ]);

    $task->delete();

    expect(ScheduledTaskRun::count())->toBe(0);
});

test('a scheduled task still fires when the scheduler is a few minutes late', function () {
    Queue::fake();
    // Several minutes past the 06:00 occurrence — the exact minute was missed.
    Carbon::setTestNow(Carbon::create(2026, 12, 2, 6, 30, 0, 'Europe/Budapest'));

    dueScheduledTask();

    $this->artisan('scheduled-tasks:run')->assertSuccessful();

    expect(PromptRun::count())->toBe(1);
});

test('a scheduled task does not fire before its next occurrence', function () {
    Queue::fake();
    // Before today's 06:00 occurrence, and the last run already covered yesterday's.
    Carbon::setTestNow(Carbon::create(2026, 12, 2, 5, 0, 0, 'Europe/Budapest'));

    dueScheduledTask();

    $this->artisan('scheduled-tasks:run')->assertSuccessful();

    expect(PromptRun::count())->toBe(0);
});

test('an inactive scheduled task never fires', function () {
    Queue::fake();
    Carbon::setTestNow(Carbon::create(2026, 12, 2, 6, 5, 0, 'Europe/Budapest'));

    dueScheduledTask(['is_active' => false]);

    $this->artisan('scheduled-tasks:run')->assertSuccessful();

    expect(PromptRun::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('a scheduled task with no agent or project is skipped', function (bool $withAgent, bool $withProject) {
    Queue::fake();
    Carbon::setTestNow(Carbon::create(2026, 12, 2, 6, 5, 0, 'Europe/Budapest'));

    dueScheduledTask([
        'agent_id' => $withAgent ? Agent::factory() : null,
        'project_id' => $withProject ? Project::factory() : null,
    ]);

    $this->artisan('scheduled-tasks:run')->assertSuccessful();

    expect(PromptRun::count())->toBe(0);
})->with([
    'no agent' => [false, true],
    'no project' => [true, false],
]);
