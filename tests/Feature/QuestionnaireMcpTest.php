<?php

use App\Enums\QuestionnaireStatus;
use App\Mail\MailboxMessage;
use App\Mcp\Servers\QuestionnaireServer;
use App\Mcp\Tools\CreateQuestionnaireTool;
use App\Mcp\Tools\GetQuestionnaireTool;
use App\Mcp\Tools\ListQuestionnairesTool;
use App\Mcp\Tools\SendQuestionnaireTool;
use App\Models\Agent;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Questionnaire;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->project = Project::factory()->create();
    $this->agent = Agent::factory()->create();
    Mailbox::factory()->create([
        'agent_id' => $this->agent->id,
        'project_id' => $this->project->id,
    ]);
    $this->run = PromptRun::factory()->inContext([
        'project_id' => $this->project->id,
        'agent_id' => $this->agent->id,
    ])->create();
    putenv(QuestionnaireServer::PROMPT_RUN_ENV.'='.$this->run->id);
});

afterEach(function () {
    putenv(QuestionnaireServer::PROMPT_RUN_ENV);
});

test('create-questionnaire creates a draft with its questions attributed to the run', function () {
    QuestionnaireServer::tool(CreateQuestionnaireTool::class, [
        'title' => 'Igényfelmérés',
        'description' => 'Pár kérdés a kezdéshez.',
        'recipient_email' => 'kulso@example.test',
        'questions' => [
            ['label' => 'Mi a cél?', 'type' => 'textarea', 'required' => true],
            ['label' => 'Mikorra kell?', 'type' => 'text'],
        ],
    ])->assertOk();

    $questionnaire = Questionnaire::sole();

    expect($questionnaire)
        ->project_id->toBe($this->project->id)
        ->created_by_agent_id->toBe($this->agent->id)
        ->recipient_email->toBe('kulso@example.test')
        ->recipient_user_id->toBeNull()
        ->status->toBe(QuestionnaireStatus::Draft);

    expect($questionnaire->questions)->toHaveCount(2);
    expect($questionnaire->questions->first())
        ->label->toBe('Mi a cél?')
        ->required->toBeTrue()
        ->position->toBe(0);
});

test('create-questionnaire binds a known user as the recipient', function () {
    $user = User::factory()->create(['email' => 'belso@example.test']);

    QuestionnaireServer::tool(CreateQuestionnaireTool::class, [
        'title' => 'Belső kérdőív',
        'recipient_email' => 'BELSO@example.test',
        'questions' => [['label' => 'Oké?']],
    ])->assertOk();

    expect(Questionnaire::sole()->recipient_user_id)->toBe($user->id);
});

test('create-questionnaire refuses to run outside an agent run', function () {
    putenv(QuestionnaireServer::PROMPT_RUN_ENV);

    QuestionnaireServer::tool(CreateQuestionnaireTool::class, [
        'title' => 'Nope',
        'recipient_email' => 'x@example.test',
        'questions' => [['label' => 'q']],
    ])->assertHasErrors(['csak egy agent-futásból használható']);

    expect(Questionnaire::count())->toBe(0);
});

test('send-questionnaire e-mails the link and marks it sent', function () {
    $questionnaire = Questionnaire::factory()->for($this->project)->create([
        'created_by_agent_id' => $this->agent->id,
        'recipient_email' => 'kulso@example.test',
    ]);

    QuestionnaireServer::tool(SendQuestionnaireTool::class, [
        'questionnaire_id' => $questionnaire->id,
    ])->assertOk()->assertSee('kiküldve');

    expect($questionnaire->refresh()->status)->toBe(QuestionnaireStatus::Sent);
    expect($questionnaire->sent_at)->not->toBeNull();

    Mail::assertSent(MailboxMessage::class, fn (MailboxMessage $mail) => $mail->hasTo('kulso@example.test'));
});

test('send-questionnaire refuses a questionnaire from another project', function () {
    $other = Questionnaire::factory()->create(['created_by_agent_id' => $this->agent->id]);

    QuestionnaireServer::tool(SendQuestionnaireTool::class, [
        'questionnaire_id' => $other->id,
    ])->assertHasErrors(['Nincs']);

    Mail::assertNothingSent();
});

test('get-questionnaire returns the questions and saved answers', function () {
    $questionnaire = Questionnaire::factory()->for($this->project)->create();
    $questionnaire->questions()->create(['label' => 'Szín?', 'answer' => 'kék', 'position' => 0]);

    QuestionnaireServer::tool(GetQuestionnaireTool::class, [
        'questionnaire_id' => $questionnaire->id,
    ])->assertOk()->assertSee('kék');
});

test('list-questionnaires lists the project questionnaires and filters by status', function () {
    Questionnaire::factory()->for($this->project)->create(['title' => 'Piszkozat egy']);
    Questionnaire::factory()->for($this->project)->sent()->create(['title' => 'Kiküldött egy']);

    QuestionnaireServer::tool(ListQuestionnairesTool::class, [])
        ->assertOk()
        ->assertSee('Piszkozat egy')
        ->assertSee('Kiküldött egy');

    QuestionnaireServer::tool(ListQuestionnairesTool::class, ['status' => 'sent'])
        ->assertOk()
        ->assertSee('Kiküldött egy')
        ->assertDontSee('Piszkozat egy');
});
