<?php

use App\Enums\QuestionnaireStatus;
use App\Enums\QuestionType;
use App\Jobs\RunClaudePrompt;
use App\Mail\MailboxMessage;
use App\Models\Agent;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\Questionnaire;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

test('the fill link is built against APP_URL, not the request host', function () {
    // Questionnaires are created/sent from agent (MCP) runs whose request arrives
    // on the internal sandbox host (host.docker.internal). The emailed link must
    // still point at the human-reachable APP_URL host, not that internal one.
    config(['app.url' => 'https://devtool.example.test']);

    $questionnaire = Questionnaire::factory()->sent()->create();

    expect($questionnaire->fillUrl())
        ->toBe('https://devtool.example.test/q/'.$questionnaire->token)
        ->not->toContain('host.docker.internal');
});

test('an external recipient can open the fill-in form with the token', function () {
    $questionnaire = Questionnaire::factory()->sent()->create();
    $questionnaire->questions()->create(['label' => 'Mi a cél?', 'position' => 0]);

    $this->get(route('questionnaire.fill', $questionnaire->token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Questionnaires/Public/Fill')
            ->where('editable', true)
            ->where('questionnaire.title', $questionnaire->title));
});

test('saving answers stores them as a draft and leaves the status unchanged', function () {
    $questionnaire = Questionnaire::factory()->sent()->create();
    $question = $questionnaire->questions()->create(['label' => 'Mi a cél?', 'position' => 0]);

    $this->patch(route('questionnaire.save', $questionnaire->token), [
        'answers' => [$question->id => 'Gyorsabb oldal'],
    ])->assertRedirect();

    expect($question->refresh()->answer)->toBe('Gyorsabb oldal');
    expect($questionnaire->refresh()->status)->toBe(QuestionnaireStatus::Sent);
});

test('a numeric answer from a number question is saved as a string', function () {
    $questionnaire = Questionnaire::factory()->sent()->create();
    $question = $questionnaire->questions()->create([
        'label' => 'Hány fő?',
        'type' => QuestionType::Number,
        'position' => 0,
    ]);

    // The number input's v-model yields a JavaScript number, not a string.
    $this->patch(route('questionnaire.save', $questionnaire->token), [
        'answers' => [$question->id => 42],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($question->refresh()->answer)->toBe('42');
});

test('submitting the answers marks the questionnaire answered', function () {
    $questionnaire = Questionnaire::factory()->sent()->create();
    $question = $questionnaire->questions()->create(['label' => 'Mi a cél?', 'required' => true, 'position' => 0]);

    $this->post(route('questionnaire.submit', $questionnaire->token), [
        'answers' => [$question->id => 'Kész cél'],
    ])->assertRedirect(route('questionnaire.fill', $questionnaire->token));

    expect($question->refresh()->answer)->toBe('Kész cél');
    expect($questionnaire->refresh())
        ->status->toBe(QuestionnaireStatus::Answered)
        ->answered_at->not->toBeNull();
});

test('submitting fails validation when a required question is unanswered', function () {
    $questionnaire = Questionnaire::factory()->sent()->create();
    $question = $questionnaire->questions()->create(['label' => 'Kötelező?', 'required' => true, 'position' => 0]);

    $this->post(route('questionnaire.submit', $questionnaire->token), [
        'answers' => [$question->id => '   '],
    ])->assertSessionHasErrors("answers.{$question->id}");

    expect($questionnaire->refresh()->status)->toBe(QuestionnaireStatus::Sent);
});

test('a user-bound questionnaire requires the recipient to be logged in', function () {
    $recipient = User::factory()->create(['email' => 'belso@example.test']);
    $other = User::factory()->create();
    $questionnaire = Questionnaire::factory()->sent()->recipient('belso@example.test')->create();

    // Guest is sent to login.
    $this->get(route('questionnaire.fill', $questionnaire->token))
        ->assertRedirect(route('login'));

    // The wrong user is forbidden.
    $this->actingAs($other)
        ->get(route('questionnaire.fill', $questionnaire->token))
        ->assertForbidden();

    // The recipient may open it.
    $this->actingAs($recipient)
        ->get(route('questionnaire.fill', $questionnaire->token))
        ->assertOk();
});

test('approving queues a run for the sending agent with the answers', function () {
    Queue::fake();

    $project = Project::factory()->create();
    $agent = Agent::factory()->create();
    $questionnaire = Questionnaire::factory()->forProject($project, $agent)->answered()->create();
    $questionnaire->questions()->create(['label' => 'Mi a cél?', 'answer' => 'Gyorsaság', 'position' => 0]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('questionnaires.approve', $questionnaire))
        ->assertRedirect(route('questionnaires.show', $questionnaire));

    $questionnaire->refresh();

    expect($questionnaire)
        ->status->toBe(QuestionnaireStatus::Approved)
        ->approved_by_user_id->toBe($user->id)
        ->prompt_run_id->not->toBeNull();

    Queue::assertPushed(RunClaudePrompt::class);
});

test('resending e-mails the link again and keeps the answered status', function () {
    Mail::fake();

    $project = Project::factory()->create();
    $agent = Agent::factory()->create();
    Mailbox::factory()->create(['agent_id' => $agent->id, 'project_id' => $project->id]);
    $questionnaire = Questionnaire::factory()
        ->forProject($project, $agent)
        ->recipient('cimzett@example.test')
        ->answered()
        ->create();
    $questionnaire->questions()->create(['label' => 'Mi a cél?', 'answer' => 'X', 'position' => 0]);

    $this->actingAs(User::factory()->create())
        ->post(route('questionnaires.resend', $questionnaire))
        ->assertRedirect();

    Mail::assertSent(MailboxMessage::class);
    expect($questionnaire->refresh()->status)->toBe(QuestionnaireStatus::Answered);
});

test('an approved questionnaire link cannot be resent', function () {
    Mail::fake();

    $agent = Agent::factory()->create();
    Mailbox::factory()->create(['agent_id' => $agent->id]);
    $questionnaire = Questionnaire::factory()->fromAgent($agent)->create([
        'status' => QuestionnaireStatus::Approved,
    ]);

    $this->actingAs(User::factory()->create())
        ->post(route('questionnaires.resend', $questionnaire))
        ->assertRedirect();

    Mail::assertNothingSent();
    expect($questionnaire->refresh()->status)->toBe(QuestionnaireStatus::Approved);
});

test('the internal review page lists and shows questionnaires', function () {
    $user = User::factory()->create();
    $questionnaire = Questionnaire::factory()->answered()->create();
    $questionnaire->questions()->create(['label' => 'Mi a cél?', 'answer' => 'X', 'position' => 0]);

    $this->actingAs($user)->get(route('questionnaires.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Questionnaires/Index'));

    $this->actingAs($user)->get(route('questionnaires.show', $questionnaire))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Questionnaires/Show')
            ->where('canApprove', true));
});
