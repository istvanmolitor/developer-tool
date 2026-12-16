<?php

use App\Mcp\Servers\MessageServer;
use App\Mcp\Servers\TaskServer;
use App\Mcp\Tools\GetTaskFocusTool;
use App\Mcp\Tools\SendMessageTool;
use App\Models\Agent;
use App\Models\AgentMessage;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Task;
use App\Models\TaskComment;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->project = Project::factory()->create(['name' => 'alpha']);
    $this->alice = Agent::factory()->create(['name' => 'alice']);
    $this->bob = Agent::factory()->create(['name' => 'bob']);
    $this->task = Task::factory()->create([
        'project_id' => $this->project->id,
        'agent_id' => $this->alice->id,
        'title' => 'Fókusz feladat',
        'description' => 'A feladat definíciója.',
    ]);
});

afterEach(function () {
    putenv(TaskServer::PROMPT_RUN_ENV);
    putenv(MessageServer::PROMPT_RUN_ENV);
});

/** Bind the next TaskServer call to a (not finished) run of $agent on $this->task. */
function focusAs(Agent $agent): void
{
    $run = PromptRun::factory()
        ->inContext([
            'project_id' => test()->project->id,
            'agent_id' => $agent->id,
            'task_id' => test()->task->id,
        ])
        ->create();

    putenv(TaskServer::PROMPT_RUN_ENV.'='.$run->id);
}

/** A finished run of $agent on $this->task, ending at $finishedAt. */
function finishedRun(Agent $agent, \Carbon\CarbonInterface $finishedAt): void
{
    PromptRun::factory()
        ->completed()
        ->inContext([
            'project_id' => test()->project->id,
            'agent_id' => $agent->id,
            'task_id' => test()->task->id,
        ])
        ->create(['finished_at' => $finishedAt]);
}

function handoff(Agent $from, Agent $to, string $body, \Carbon\CarbonInterface $at): AgentMessage
{
    return AgentMessage::factory()->for(test()->project)->create([
        'task_id' => test()->task->id,
        'sender_agent_id' => $from->id,
        'recipient_agent_id' => $to->id,
        'body' => $body,
        'created_at' => $at,
    ]);
}

test('get-task-focus returns the definition and the directed message, not the comment history', function () {
    handoff($this->bob, $this->alice, 'Fejezd be a validációt.', now());
    TaskComment::factory()->create([
        'task_id' => $this->task->id,
        'agent_id' => $this->bob->id,
        'body' => 'Régi naplóbejegyzés a szálból.',
    ]);

    focusAs($this->alice);

    TaskServer::tool(GetTaskFocusTool::class, ['task_id' => $this->task->id])
        ->assertOk()
        ->assertSee('A feladat definíciója.')
        ->assertSee('Fejezd be a validációt.')
        ->assertSee('"assigned_to_you":true')
        ->assertDontSee('Régi naplóbejegyzés a szálból.');
});

test('after a finished round, get-task-focus shows only messages newer than that round', function () {
    $t0 = Carbon::parse('2026-01-01 10:00:00');

    // Alice's first round ended at $t0.
    finishedRun($this->alice, $t0);

    handoff($this->bob, $this->alice, 'Első kör üzenete.', $t0->copy()->subMinute());
    handoff($this->bob, $this->alice, 'Új kör üzenete.', $t0->copy()->addMinute());

    focusAs($this->alice);

    TaskServer::tool(GetTaskFocusTool::class, ['task_id' => $this->task->id])
        ->assertOk()
        ->assertSee('Új kör üzenete.')
        ->assertDontSee('Első kör üzenete.');
});

test('with no finished round yet, get-task-focus shows every message addressed to the agent', function () {
    handoff($this->bob, $this->alice, 'Első pontosítás.', now()->subMinute());
    handoff($this->bob, $this->alice, 'Második pontosítás.', now());

    focusAs($this->alice);

    TaskServer::tool(GetTaskFocusTool::class, ['task_id' => $this->task->id])
        ->assertOk()
        ->assertSee('Első pontosítás.')
        ->assertSee('Második pontosítás.');
});

test('get-task-focus does not show messages addressed to another agent', function () {
    handoff($this->alice, $this->bob, 'Bobnak szól.', now());

    focusAs($this->alice);

    TaskServer::tool(GetTaskFocusTool::class, ['task_id' => $this->task->id])
        ->assertOk()
        ->assertDontSee('Bobnak szól.');
});

test('send-message stores the task_id for a task hand-off', function () {
    $run = PromptRun::factory()
        ->inContext(['project_id' => $this->project->id, 'agent_id' => $this->bob->id])
        ->create();
    putenv(MessageServer::PROMPT_RUN_ENV.'='.$run->id);

    MessageServer::tool(SendMessageTool::class, [
        'to' => 'alice',
        'body' => 'Átadom neked.',
        'task_id' => $this->task->id,
    ])->assertOk();

    expect(AgentMessage::sole())
        ->task_id->toBe($this->task->id)
        ->recipient_agent_id->toBe($this->alice->id);
});

test('send-message rejects a task from another project', function () {
    $other = Project::factory()->create(['name' => 'beta']);
    $otherTask = Task::factory()->create(['project_id' => $other->id]);

    $run = PromptRun::factory()
        ->inContext(['project_id' => $this->project->id, 'agent_id' => $this->bob->id])
        ->create();
    putenv(MessageServer::PROMPT_RUN_ENV.'='.$run->id);

    MessageServer::tool(SendMessageTool::class, [
        'to' => 'alice',
        'body' => 'Rossz projekt.',
        'task_id' => $otherTask->id,
    ])->assertHasErrors(["Nincs {$otherTask->id} azonosítójú feladat ebben a projektben."]);

    expect(AgentMessage::count())->toBe(0);
});
