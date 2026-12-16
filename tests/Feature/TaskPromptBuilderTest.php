<?php

use App\Models\Agent;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\Task;
use App\Services\TaskPromptBuilder;

test('the task prompt names the task and tells the agent to read its context', function () {
    $project = Project::factory()->create(['name' => 'webshop']);
    $task = Task::factory()->for($project)->for(Agent::factory())->create();

    expect(app(TaskPromptBuilder::class)->build($project, $task))
        ->toContain("#{$task->id}", '„webshop”', "get-task-focus` eszközt hívd (task_id: {$task->id})")
        ->not->toContain('send-email');
});

test('an agent with a mailbox is told to report the result to the customer when it closes the task', function () {
    $project = Project::factory()->create();
    $agent = Agent::factory()->create();
    Mailbox::factory()->create(['agent_id' => $agent->id, 'project_id' => $project->id]);
    $task = Task::factory()->for($project)->for($agent)->create();

    expect(app(TaskPromptBuilder::class)->build($project, $task))
        ->toContain('`send-email`', 'a megrendelő neve és e-mail címe');
});
