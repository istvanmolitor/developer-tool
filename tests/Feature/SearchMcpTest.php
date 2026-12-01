<?php

use App\Enums\TaskStatus;
use App\Mcp\Servers\AgentServer;
use App\Mcp\Servers\DocumentServer;
use App\Mcp\Servers\MailServer;
use App\Mcp\Servers\MessageServer;
use App\Mcp\Servers\TaskServer;
use App\Mcp\Tools\SearchCommentsTool;
use App\Mcp\Tools\SearchDocumentsTool;
use App\Mcp\Tools\SearchMailTool;
use App\Mcp\Tools\SearchMessagesTool;
use App\Mcp\Tools\SearchPromptRunsTool;
use App\Mcp\Tools\SearchTasksTool;
use App\Models\Agent;
use App\Models\AgentMessage;
use App\Models\Document;
use App\Models\IncomingEmail;
use App\Models\Mailbox;
use App\Models\OutgoingEmail;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Task;
use App\Models\TaskComment;

beforeEach(function () {
    $this->project = Project::factory()->create(['name' => 'alpha']);
    $this->other = Project::factory()->create(['name' => 'beta']);
    $this->agent = Agent::factory()->create(['name' => 'backend-developer']);
});

afterEach(function () {
    putenv(MailServer::PROMPT_RUN_ENV);
});

/**
 * Start a run-bound server as the given agent on the given project.
 */
function startSearchRunAs(Agent $agent, Project $project): PromptRun
{
    $run = PromptRun::factory()->inContext(['agent_id' => $agent->id, 'project_id' => $project->id])->create();
    putenv(MailServer::PROMPT_RUN_ENV.'='.$run->id);

    return $run;
}

test('the servers register their search tools', function () {
    TaskServer::tool(SearchTasksTool::class);
    TaskServer::tool(SearchCommentsTool::class);
    DocumentServer::tool(SearchDocumentsTool::class);
    AgentServer::tool(SearchPromptRunsTool::class);
})->throwsNoExceptions();

test('search-tasks finds a task by its description and names the project', function () {
    $task = Task::factory()->for($this->project)->create([
        'title' => 'Számlázó modul',
        'description' => 'A PDF generálás elhasal nagy tételszámnál.',
    ]);
    Task::factory()->for($this->project)->create(['title' => 'Egészen más', 'description' => null]);

    TaskServer::tool(SearchTasksTool::class, ['query' => 'pdf generalas'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('"id":'.$task->id)
        ->assertSee('Számlázó modul')
        ->assertSee('"project":"alpha"');
});

test('search-tasks filters by status', function () {
    Task::factory()->for($this->project)->create(['title' => 'Kereső javítás', 'status' => TaskStatus::Done]);
    Task::factory()->for($this->project)->create(['title' => 'Kereső bővítés', 'status' => TaskStatus::Todo]);

    TaskServer::tool(SearchTasksTool::class, ['query' => 'kereso', 'status' => 'todo'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('Kereső bővítés');
});

test('search-tasks keeps to the run project unless another one is named', function () {
    Task::factory()->for($this->project)->create(['title' => 'Kereső az alphán']);
    Task::factory()->for($this->other)->create(['title' => 'Kereső a betán']);

    startSearchRunAs($this->agent, $this->project);

    TaskServer::tool(SearchTasksTool::class, ['query' => 'kereso'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('Kereső az alphán');

    TaskServer::tool(SearchTasksTool::class, ['query' => 'kereso', 'project' => 'beta'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('Kereső a betán');
});

test('search-tasks errors on an unknown project', function () {
    TaskServer::tool(SearchTasksTool::class, ['query' => 'kereso', 'project' => 'nincs-ilyen'])
        ->assertHasErrors();
});

test('search-tasks needs a query of at least two characters', function () {
    TaskServer::tool(SearchTasksTool::class, ['query' => 'a'])->assertHasErrors();
});

test('search-comments finds a comment and points at its task', function () {
    $task = Task::factory()->for($this->project)->create(['title' => 'Számlázó modul']);
    TaskComment::factory()->create([
        'task_id' => $task->id,
        'agent_id' => $this->agent->id,
        'body' => 'A kerekítést a NAV szabálya szerint javítottam.',
    ]);

    TaskServer::tool(SearchCommentsTool::class, ['query' => 'kerekites'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('"task_id":'.$task->id)
        ->assertSee('backend-developer');
});

test('search-comments can be narrowed to one task', function () {
    $task = Task::factory()->for($this->project)->create();
    $otherTask = Task::factory()->for($this->project)->create();
    TaskComment::factory()->create(['task_id' => $task->id, 'body' => 'Kerekítés itt.']);
    TaskComment::factory()->create(['task_id' => $otherTask->id, 'body' => 'Kerekítés amott.']);

    TaskServer::tool(SearchCommentsTool::class, ['query' => 'kerekites', 'task_id' => $task->id])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('"task_id":'.$task->id);
});

test('search-documents finds a document by its content and returns its path', function () {
    Document::factory()->create([
        'project_id' => $this->project->id,
        'path' => 'specs/szamlazas.md',
        'title' => 'Számlázás specifikáció',
        'content' => 'A számla kerekítése forintra történik.',
    ]);
    Document::factory()->create(['project_id' => $this->other->id, 'path' => 'other.md', 'content' => 'Semmi köze.']);

    DocumentServer::tool(SearchDocumentsTool::class, ['query' => 'kerekitese forintra'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('specs/szamlazas.md')
        ->assertSee('"project":"alpha"');
});

test('search-prompt-runs finds a run by its prompt and output', function () {
    $run = PromptRun::factory()
        ->inContext(['agent_id' => $this->agent->id, 'project_id' => $this->project->id])
        ->completed()
        ->create([
            'prompt' => 'Javítsd a számlázó kerekítését',
            'output' => 'Kész, a kerekítés forintra megy.',
        ]);

    AgentServer::tool(SearchPromptRunsTool::class, ['query' => 'szamlazo kerekiteset'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('"id":'.$run->id)
        ->assertSee('"status":"completed"');
});

test('search-prompt-runs filters by agent', function () {
    $other = Agent::factory()->create(['name' => 'tester']);

    PromptRun::factory()->inContext(['agent_id' => $this->agent->id, 'project_id' => $this->project->id])
        ->create(['prompt' => 'Kerekítés a backenden']);
    PromptRun::factory()->inContext(['agent_id' => $other->id, 'project_id' => $this->project->id])
        ->create(['prompt' => 'Kerekítés tesztelése']);

    AgentServer::tool(SearchPromptRunsTool::class, ['query' => 'kerekites', 'agent' => 'tester'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('Kerekítés tesztelése');
});

test('search-messages only returns the run agent own correspondence', function () {
    $tester = Agent::factory()->create(['name' => 'tester']);
    $designer = Agent::factory()->create(['name' => 'ui-designer']);

    AgentMessage::factory()->create([
        'project_id' => $this->project->id,
        'sender_agent_id' => $this->agent->id,
        'recipient_agent_id' => $tester->id,
        'body' => 'A kerekítés kész, tesztelhető.',
    ]);
    AgentMessage::factory()->create([
        'project_id' => $this->project->id,
        'sender_agent_id' => $tester->id,
        'recipient_agent_id' => $designer->id,
        'body' => 'A kerekítés a designt nem érinti.',
    ]);

    startSearchRunAs($this->agent, $this->project);

    MessageServer::tool(SearchMessagesTool::class, ['query' => 'kerekites'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('backend-developer → tester')
        ->assertSee('"sent_by_me":true');
});

test('search-messages can be narrowed to one counterpart', function () {
    $tester = Agent::factory()->create(['name' => 'tester']);
    $designer = Agent::factory()->create(['name' => 'ui-designer']);

    AgentMessage::factory()->create([
        'project_id' => $this->project->id,
        'sender_agent_id' => $this->agent->id,
        'recipient_agent_id' => $tester->id,
        'body' => 'Kerekítés kész.',
    ]);
    AgentMessage::factory()->create([
        'project_id' => $this->project->id,
        'sender_agent_id' => $designer->id,
        'recipient_agent_id' => $this->agent->id,
        'body' => 'Kerekítés a felületen is?',
    ]);

    startSearchRunAs($this->agent, $this->project);

    MessageServer::tool(SearchMessagesTool::class, ['query' => 'kerekites', 'with' => 'ui-designer'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('ui-designer → backend-developer');
});

test('search-mail searches the incoming and outgoing mail of the agent mailbox', function () {
    $mailbox = Mailbox::factory()->create(['agent_id' => $this->agent->id, 'project_id' => $this->project->id]);
    IncomingEmail::factory()->create([
        'mailbox_id' => $mailbox->id,
        'subject' => 'Hibás számla',
        'body_text' => 'A kerekítés rosszul jön ki.',
    ]);
    OutgoingEmail::factory()->create([
        'mailbox_id' => $mailbox->id,
        'subject' => 'Re: Hibás számla',
        'body_text' => 'A kerekítést javítottuk.',
    ]);

    startSearchRunAs($this->agent, $this->project);

    MailServer::tool(SearchMailTool::class, ['query' => 'kerekites'])
        ->assertOk()
        ->assertSee('"total":2')
        ->assertSee('"direction":"incoming"')
        ->assertSee('"direction":"outgoing"');

    MailServer::tool(SearchMailTool::class, ['query' => 'kerekites', 'direction' => 'incoming'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('Hibás számla');
});

test('search-mail does not reach into another agent mailbox', function () {
    $other = Agent::factory()->create(['name' => 'support']);
    $mailbox = Mailbox::factory()->create(['agent_id' => $other->id, 'project_id' => $this->project->id]);
    IncomingEmail::factory()->create(['mailbox_id' => $mailbox->id, 'body_text' => 'Titkos kerekítés.']);

    $mine = Mailbox::factory()->create(['agent_id' => $this->agent->id, 'project_id' => $this->project->id]);
    IncomingEmail::factory()->create(['mailbox_id' => $mine->id, 'body_text' => 'Saját kerekítés.']);

    startSearchRunAs($this->agent, $this->project);

    MailServer::tool(SearchMailTool::class, ['query' => 'kerekites'])
        ->assertOk()
        ->assertSee('"total":1')
        ->assertSee('Saját kerekítés');
});

test('search-mail errors outside a run and without a mailbox', function () {
    MailServer::tool(SearchMailTool::class, ['query' => 'kerekites'])->assertHasErrors();

    startSearchRunAs($this->agent, $this->project);

    MailServer::tool(SearchMailTool::class, ['query' => 'kerekites'])->assertHasErrors();
});
