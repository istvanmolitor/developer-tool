<?php

use App\Models\Agent;
use App\Models\AgentContext;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\TaskChange;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Create a finished prompt run that worked on the given task (through a task
 * agent context), with the given USD cost.
 */
function runOnTask(Task $task, ?Agent $agent, float $cost, string $status = 'completed'): PromptRun
{
    $context = AgentContext::factory()->create([
        'project_id' => $task->project_id,
        'task_id' => $task->id,
        'agent_id' => $agent?->id,
    ]);

    return PromptRun::factory()->create([
        'agent_context_id' => $context->id,
        'cost_usd' => $cost,
        'status' => $status,
        'started_at' => now()->subMinutes(5),
        'finished_at' => now(),
    ]);
}

test('guests are redirected from the sprint detail view', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);

    $this->get(route('projects.sprints.show', [$project, $sprint]))
        ->assertRedirect(route('login'));
});

test('the show page lists the sprint tasks with their cost and run count', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);

    $task = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id, 'status' => 'done']);
    runOnTask($task, null, 2.5);
    runOnTask($task, null, 1.5);

    // A task of the same project but another sprint must not appear.
    Task::factory()->create(['project_id' => $project->id]);

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.show', [$project, $sprint]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Projects/Sprints/Show')
            ->has('tasks.data', 1)
            ->where('tasks.data.0.id', $task->id)
            ->where('tasks.data.0.cost_usd', 4)
            ->where('tasks.data.0.run_count', 2)
            ->where('summary.total_cost', 4)
            ->where('summary.task_count', 1)
            ->where('summary.done_count', 1)
        );
});

test('the show page sorts the tasks by cost', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);

    $cheap = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id]);
    $pricey = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id]);
    $mid = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id]);
    runOnTask($cheap, null, 1.0);
    runOnTask($pricey, null, 9.0);
    runOnTask($mid, null, 5.0);

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.show', [$project, $sprint]).'?sort=cost')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('tasks.data.0.id', $pricey->id)
            ->where('tasks.data.1.id', $mid->id)
            ->where('tasks.data.2.id', $cheap->id)
            ->where('filters.sort', 'cost')
        );
});

test('the show page paginates the sprint tasks', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);
    Task::factory()->count(25)->create(['project_id' => $project->id, 'sprint_id' => $sprint->id]);

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.show', [$project, $sprint]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('tasks.data', 20)
            ->where('tasks.total', 25)
            ->where('tasks.last_page', 2)
        );
});

test('the economics view aggregates cost by task and by agent', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);
    $alice = Agent::factory()->create(['name' => 'Alice']);
    $bob = Agent::factory()->create(['name' => 'Bob']);

    $taskA = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id]);
    $taskB = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id]);
    runOnTask($taskA, $alice, 6.0);
    runOnTask($taskA, $bob, 2.0);
    runOnTask($taskB, $bob, 1.0);

    // Another sprint's spend must not leak into this one.
    $otherSprint = Sprint::factory()->create(['project_id' => $project->id]);
    $otherTask = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $otherSprint->id]);
    runOnTask($otherTask, $alice, 50.0);

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.economics', [$project, $sprint]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Projects/Sprints/Economics')
            ->where('economics.total_cost', 9)
            ->where('economics.run_count', 3)
            ->has('economics.by_task', 2)
            ->where('economics.by_task.0.task_id', $taskA->id)
            ->where('economics.by_task.0.cost', 8)
            ->has('economics.by_agent', 2)
            ->where('economics.by_agent.0.name', 'Alice')
            ->where('economics.by_agent.0.cost', 6)
            ->where('economics.top_agent.name', 'Alice')
        );
});

test('the agents view aggregates each agent work on the sprint', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create(['project_id' => $project->id]);
    $alice = Agent::factory()->create(['name' => 'Alice']);

    $task = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id]);
    runOnTask($task, $alice, 3.0, 'completed');
    runOnTask($task, $alice, 1.0, 'failed');

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.agents', [$project, $sprint]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Projects/Sprints/Agents')
            ->has('agents', 1)
            ->where('agents.0.name', 'Alice')
            ->where('agents.0.run_count', 2)
            ->where('agents.0.completed', 1)
            ->where('agents.0.failed', 1)
            ->where('agents.0.task_count', 1)
            ->where('agents.0.cost', 4)
        );
});

test('the timeline view returns a burndown, activity and feed', function () {
    $project = Project::factory()->create();
    $sprint = Sprint::factory()->create([
        'project_id' => $project->id,
        'start_date' => now()->subDays(5)->toDateString(),
        'end_date' => now()->addDays(2)->toDateString(),
    ]);

    $done = Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id, 'status' => 'done']);
    Task::factory()->create(['project_id' => $project->id, 'sprint_id' => $sprint->id, 'status' => 'todo']);
    TaskChange::factory()->create([
        'task_id' => $done->id,
        'changes' => ['status' => ['old' => 'in_progress', 'new' => 'done']],
    ]);
    runOnTask($done, null, 2.0);

    $this->actingAs(User::factory()->create())
        ->get(route('projects.sprints.timeline', [$project, $sprint]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Projects/Sprints/Timeline')
            ->where('burndown.total', 2)
            ->has('burndown.dates')
            ->has('burndown.remaining')
            ->has('activity.dates')
            ->has('feed')
        );
});
