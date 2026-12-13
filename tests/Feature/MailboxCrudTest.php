<?php

use App\Enums\MailEncryption;
use App\Jobs\RunClaudePrompt;
use App\Models\Agent;
use App\Models\Attachment;
use App\Models\IncomingEmail;
use App\Models\Mailbox;
use App\Models\OutgoingEmail;
use App\Models\Project;
use App\Models\PromptRun;
use App\Models\User;
use App\Services\Mail\ImapMailFetcher;
use App\Services\MailboxService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array<string, mixed>
 */
function mailboxPayload(array $overrides = []): array
{
    return [
        'name' => 'AI agent 1',
        'email' => 'agent1@example.test',
        'from_name' => 'AI Agent',
        'username' => 'agent1@example.test',
        'password' => 'secret-password',
        'imap_host' => 'imap.example.test',
        'imap_port' => 993,
        'imap_encryption' => 'ssl',
        'imap_folder' => 'INBOX',
        'smtp_host' => 'smtp.example.test',
        'smtp_port' => 465,
        'smtp_encryption' => 'ssl',
        'is_active' => true,
        ...$overrides,
    ];
}

test('guests are redirected from the mailboxes index', function () {
    $this->get(route('mailboxes.index'))->assertRedirect(route('login'));
});

test('the mailboxes index lists every mailbox without exposing passwords', function () {
    Mailbox::factory()->count(2)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('mailboxes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Mailboxes/Index')
            ->has('mailboxes', 2)
            ->missing('mailboxes.0.password')
        );
});

test('a mailbox connection page shows its details and counts', function () {
    $mailbox = Mailbox::factory()->create();
    IncomingEmail::factory()->count(3)->for($mailbox)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('mailboxes.show', $mailbox))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Mailboxes/Show')
            ->where('mailbox.id', $mailbox->id)
            ->missing('mailbox.password')
            ->where('incomingEmailsCount', 3)
        );
});

test('the incoming page lists the received emails', function () {
    $mailbox = Mailbox::factory()->create();
    IncomingEmail::factory()->count(3)->for($mailbox)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('mailboxes.incoming', $mailbox))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Mailboxes/Incoming')
            ->has('incomingEmails.data', 3)
            ->where('incomingEmailsCount', 3)
        );
});

test('a mailbox can be created and its password is stored encrypted', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('mailboxes.store'), mailboxPayload())
        ->assertRedirect(route('mailboxes.index'));

    $mailbox = Mailbox::where('name', 'AI agent 1')->firstOrFail();

    expect($mailbox->password)->toBe('secret-password')
        ->and($mailbox->imap_encryption)->toBe(MailEncryption::Ssl)
        ->and(DB::table('mailboxes')->value('password'))->not->toBe('secret-password');
});

test('a mailbox requires its connection data', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('mailboxes.store'), [])
        ->assertSessionHasErrors(['name', 'email', 'username', 'password', 'imap_host', 'imap_port', 'smtp_host', 'smtp_port']);
});

test('a mailbox rejects an unknown encryption and a duplicate name', function () {
    Mailbox::factory()->create(['name' => 'AI agent 1']);

    $this->actingAs(User::factory()->create())
        ->post(route('mailboxes.store'), mailboxPayload(['imap_encryption' => 'rot13']))
        ->assertSessionHasErrors(['name', 'imap_encryption']);
});

test('a mailbox can be assigned to an agent and unassigned again', function () {
    $agent = Agent::factory()->create();
    $mailbox = Mailbox::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('mailboxes.update', $mailbox), mailboxPayload(['agent_id' => $agent->id]))
        ->assertSessionHasNoErrors();

    expect($mailbox->fresh()->agent_id)->toBe($agent->id);

    $this->actingAs($user)
        ->put(route('mailboxes.update', $mailbox), mailboxPayload(['agent_id' => '']))
        ->assertSessionHasNoErrors();

    expect($mailbox->fresh()->agent_id)->toBeNull();
});

test('a mailbox rejects an unknown agent', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('mailboxes.store'), mailboxPayload(['agent_id' => 999_999]))
        ->assertSessionHasErrors('agent_id');

    $this->assertDatabaseCount('mailboxes', 0);
});

test('deleting an agent keeps its mailbox but clears the assignment', function () {
    $agent = Agent::factory()->create();
    $mailbox = Mailbox::factory()->for($agent)->create();

    $agent->delete();

    expect($mailbox->fresh())->not->toBeNull()
        ->agent_id->toBeNull();
});

test('the mailbox form offers the agents and the pages show the assigned one', function () {
    $agent = Agent::factory()->create(['name' => 'backend-fejleszto']);
    $mailbox = Mailbox::factory()->for($agent)->create();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('mailboxes.edit', $mailbox))
        ->assertInertia(fn (Assert $page) => $page
            ->where('agents.0', ['id' => $agent->id, 'name' => 'backend-fejleszto'])
            ->where('mailbox.agent_id', $agent->id));

    $this->actingAs($user)
        ->get(route('mailboxes.index'))
        ->assertInertia(fn (Assert $page) => $page->where('mailboxes.0.agent.name', 'backend-fejleszto'));

    $this->actingAs($user)
        ->get(route('mailboxes.show', $mailbox))
        ->assertInertia(fn (Assert $page) => $page->where('mailbox.agent.name', 'backend-fejleszto'));
});

test('updating a mailbox with an empty password keeps the stored one', function () {
    $mailbox = Mailbox::factory()->create(['password' => 'original']);

    $this->actingAs(User::factory()->create())
        ->put(route('mailboxes.update', $mailbox), mailboxPayload(['password' => '', 'smtp_port' => 587, 'smtp_encryption' => 'tls']))
        ->assertRedirect(route('mailboxes.show', $mailbox));

    expect($mailbox->fresh())
        ->password->toBe('original')
        ->smtp_port->toBe(587)
        ->smtp_encryption->toBe(MailEncryption::Tls);
});

test('updating a mailbox with a new password replaces it', function () {
    $mailbox = Mailbox::factory()->create(['password' => 'original']);

    $this->actingAs(User::factory()->create())
        ->put(route('mailboxes.update', $mailbox), mailboxPayload(['password' => 'changed']))
        ->assertRedirect();

    expect($mailbox->fresh()->password)->toBe('changed');
});

test('deleting a mailbox removes its incoming emails', function () {
    $mailbox = Mailbox::factory()->create();
    IncomingEmail::factory()->for($mailbox)->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('mailboxes.destroy', $mailbox))
        ->assertRedirect(route('mailboxes.index'));

    $this->assertDatabaseMissing('mailboxes', ['id' => $mailbox->id]);
    $this->assertDatabaseCount('incoming_emails', 0);
});

test('an incoming email can be deleted from its mailbox and from the IMAP server', function () {
    $mailbox = Mailbox::factory()->create();
    $email = IncomingEmail::factory()->for($mailbox)->create(['uid' => 42]);
    $other = IncomingEmail::factory()->for($mailbox)->create();

    $this->mock(ImapMailFetcher::class)
        ->shouldReceive('delete')
        ->once()
        ->withArgs(fn (Mailbox $given, int $uid) => $given->is($mailbox) && $uid === 42);

    $response = $this->actingAs(User::factory()->create())
        ->from(route('mailboxes.incoming', $mailbox))
        ->delete(route('mailboxes.emails.destroy', [$mailbox, $email]))
        ->assertRedirect(route('mailboxes.incoming', $mailbox));

    assertToast($response, 'Levél törölve a postafiókból és a szerverről is.');
    $this->assertModelMissing($email);
    $this->assertModelExists($other);
});

test('an incoming email is kept when the IMAP server refuses to delete it', function () {
    $mailbox = Mailbox::factory()->create();
    $email = IncomingEmail::factory()->for($mailbox)->create();

    $this->mock(ImapMailFetcher::class)
        ->shouldReceive('delete')
        ->once()
        ->andThrow(new RuntimeException('Nem sikerült törölni a levelet az IMAP szerveren.'));

    $response = $this->actingAs(User::factory()->create())
        ->from(route('mailboxes.incoming', $mailbox))
        ->delete(route('mailboxes.emails.destroy', [$mailbox, $email]))
        ->assertRedirect(route('mailboxes.incoming', $mailbox));

    assertToast($response, 'Nem sikerült törölni a levelet az IMAP szerveren.', 'error');
    $this->assertModelExists($email);
});

test('every incoming email of a mailbox can be deleted at once, emptying the server too', function () {
    $mailbox = Mailbox::factory()->create();
    IncomingEmail::factory()->count(3)->for($mailbox)->create();
    $otherMailbox = Mailbox::factory()->create();
    $kept = IncomingEmail::factory()->for($otherMailbox)->create();

    $this->mock(ImapMailFetcher::class)
        ->shouldReceive('deleteAll')
        ->once()
        ->withArgs(fn (Mailbox $given) => $given->is($mailbox))
        ->andReturn(3);

    $response = $this->actingAs(User::factory()->create())
        ->from(route('mailboxes.incoming', $mailbox))
        ->delete(route('mailboxes.destroyIncoming', $mailbox))
        ->assertRedirect(route('mailboxes.incoming', $mailbox));

    assertToast($response, '3 levél törölve a postafiókból és a szerverről is.');
    expect($mailbox->incomingEmails()->count())->toBe(0);
    $this->assertModelExists($kept);
});

test('emptying a mailbox keeps the emails when the IMAP server refuses', function () {
    $mailbox = Mailbox::factory()->create();
    IncomingEmail::factory()->count(2)->for($mailbox)->create();

    $this->mock(ImapMailFetcher::class)
        ->shouldReceive('deleteAll')
        ->once()
        ->andThrow(new RuntimeException('Nem sikerült törölni a leveleket az IMAP szerveren.'));

    $response = $this->actingAs(User::factory()->create())
        ->from(route('mailboxes.incoming', $mailbox))
        ->delete(route('mailboxes.destroyIncoming', $mailbox))
        ->assertRedirect(route('mailboxes.incoming', $mailbox));

    assertToast($response, 'Nem sikerült törölni a leveleket az IMAP szerveren.', 'error');
    expect($mailbox->incomingEmails()->count())->toBe(2);
});

test('an incoming email cannot be deleted through another mailbox', function () {
    $email = IncomingEmail::factory()->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('mailboxes.emails.destroy', [Mailbox::factory()->create(), $email]))
        ->assertNotFound();

    $this->assertModelExists($email);
});

test('telling the agent to read an email queues a prompt run on the mailbox project', function () {
    Queue::fake();
    $agent = Agent::factory()->create();
    $project = Project::factory()->create();
    $mailbox = Mailbox::factory()->for($agent)->for($project)->create();
    $email = IncomingEmail::factory()->for($mailbox)->create([
        'subject' => 'Hibajelentés',
        'body_text' => 'A belépés nem működik.',
    ]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('mailboxes.incoming', $mailbox))
        ->post(route('mailboxes.emails.read', [$mailbox, $email]))
        ->assertRedirect(route('mailboxes.incoming', $mailbox));

    $run = PromptRun::sole();

    expect($run->agentContext)
        ->agent_id->toBe($agent->id)
        ->project_id->toBe($project->id)
        ->user_id->toBe($user->id)
        ->and($run)
        ->prompt->toContain('Tárgy: Hibajelentés', 'A belépés nem működik.')
        ->and($email->fresh())
        ->read_at->not->toBeNull()
        ->prompt_run_id->toBe($run->id);

    Queue::assertPushed(RunClaudePrompt::class, fn (RunClaudePrompt $job) => $job->promptRun->is($run));
});

test('an email the agent already read is not handed over again', function () {
    Queue::fake();
    $mailbox = Mailbox::factory()->for(Agent::factory())->for(Project::factory())->create();
    $email = IncomingEmail::factory()->for($mailbox)->read()->create();

    $this->actingAs(User::factory()->create())
        ->from(route('mailboxes.incoming', $mailbox))
        ->post(route('mailboxes.emails.read', [$mailbox, $email]))
        ->assertRedirect(route('mailboxes.incoming', $mailbox));

    expect(PromptRun::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('an email stays unread when the mailbox has no agent or project', function (bool $withAgent, bool $withProject) {
    Queue::fake();
    $mailbox = Mailbox::factory()->create([
        'agent_id' => $withAgent ? Agent::factory() : null,
        'project_id' => $withProject ? Project::factory() : null,
    ]);
    $email = IncomingEmail::factory()->for($mailbox)->create();

    $this->actingAs(User::factory()->create())
        ->from(route('mailboxes.incoming', $mailbox))
        ->post(route('mailboxes.emails.read', [$mailbox, $email]))
        ->assertRedirect(route('mailboxes.incoming', $mailbox));

    expect($email->fresh()->read_at)->toBeNull()
        ->and(PromptRun::count())->toBe(0);
})->with([
    'no agent' => [false, true],
    'no project' => [true, false],
]);

test('automatic reading requires an agent and a project', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('mailboxes.store'), mailboxPayload(['auto_read' => true]))
        ->assertSessionHasErrors(['agent_id', 'project_id']);

    $this->assertDatabaseCount('mailboxes', 0);
});

test('a mailbox stores its project and automatic reading and reply settings', function () {
    $agent = Agent::factory()->create();
    $project = Project::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('mailboxes.store'), mailboxPayload([
            'agent_id' => $agent->id,
            'project_id' => $project->id,
            'auto_read' => true,
            'auto_reply' => true,
        ]))
        ->assertSessionHasNoErrors();

    expect(Mailbox::sole())
        ->project_id->toBe($project->id)
        ->auto_read->toBeTrue()
        ->auto_reply->toBeTrue();
});

test('an incoming email cannot be handed to the agent through another mailbox', function () {
    $email = IncomingEmail::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('mailboxes.emails.read', [Mailbox::factory()->create(), $email]))
        ->assertNotFound();

    expect($email->fresh()->read_at)->toBeNull();
});

test('the mailbox pages report the unread email counts', function () {
    $mailbox = Mailbox::factory()->create();
    IncomingEmail::factory()->for($mailbox)->count(2)->create();
    IncomingEmail::factory()->for($mailbox)->read()->create();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('mailboxes.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('mailboxes.0.incoming_emails_count', 3)
            ->where('mailboxes.0.unread_emails_count', 2));

    $this->actingAs($user)
        ->get(route('mailboxes.show', $mailbox))
        ->assertInertia(fn (Assert $page) => $page
            ->where('unreadEmailsCount', 2));

    $this->actingAs($user)
        ->get(route('mailboxes.incoming', $mailbox))
        ->assertInertia(fn (Assert $page) => $page
            ->where('unreadEmailsCount', 2)
            ->has('incomingEmails.data.0.read_at'));
});

/**
 * Create an attachment for the email with its file written to the (faked) private disk.
 */
function storedAttachment(IncomingEmail $email, string $content = 'file content'): Attachment
{
    $path = 'attachments/test/stored-file';
    Storage::disk('local')->put($path, $content);

    $attachment = Attachment::factory()->create([
        'filename' => 'jelentés.pdf',
        'mime_type' => 'application/pdf',
        'size' => strlen($content),
        'disk' => 'local',
        'path' => $path,
    ]);

    $email->attachments()->attach($attachment->id);

    return $attachment;
}

test('an attachment can be downloaded with its original file name', function () {
    Storage::fake('local');
    $email = IncomingEmail::factory()->create();
    $attachment = storedAttachment($email, '%PDF-1.4');

    $response = $this->actingAs(User::factory()->create())
        ->get(route('mailboxes.emails.attachments.download', [$email->mailbox, $email, $attachment]))
        ->assertOk()
        ->assertDownload('jelentes.pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Disposition'))->toContain("filename*=utf-8''jelent%C3%A9s.pdf")
        ->and($response->streamedContent())->toBe('%PDF-1.4');
});

test('an attachment cannot be downloaded through another email', function () {
    Storage::fake('local');
    $email = IncomingEmail::factory()->create();
    $otherEmail = IncomingEmail::factory()->for($email->mailbox)->create();
    $attachment = storedAttachment($email);

    $this->actingAs(User::factory()->create())
        ->get(route('mailboxes.emails.attachments.download', [$email->mailbox, $otherEmail, $attachment]))
        ->assertNotFound();
});

test('guests cannot download attachments', function () {
    Storage::fake('local');
    $email = IncomingEmail::factory()->create();
    $attachment = storedAttachment($email);

    $this->get(route('mailboxes.emails.attachments.download', [$email->mailbox, $email, $attachment]))
        ->assertRedirect(route('login'));
});

test('deleting an email removes its attachment files', function () {
    Storage::fake('local');
    $email = IncomingEmail::factory()->create();
    $attachment = storedAttachment($email);

    $this->mock(ImapMailFetcher::class)->shouldReceive('delete')->once();

    $this->actingAs(User::factory()->create())
        ->delete(route('mailboxes.emails.destroy', [$email->mailbox, $email]));

    $this->assertModelMissing($attachment);
    Storage::disk('local')->assertMissing($attachment->path);
});

test('deleting a mailbox removes the attachment files of its emails', function () {
    Storage::fake('local');
    $email = IncomingEmail::factory()->create();
    $attachment = storedAttachment($email);

    $this->actingAs(User::factory()->create())
        ->delete(route('mailboxes.destroy', $email->mailbox));

    $this->assertModelMissing($attachment);
    Storage::disk('local')->assertMissing($attachment->path);
});

test('the incoming page lists the attachments of each email', function () {
    $email = IncomingEmail::factory()->create();
    $email->attachments()->attach(Attachment::factory()->create(['filename' => 'terv.docx'])->id);

    $this->actingAs(User::factory()->create())
        ->get(route('mailboxes.incoming', $email->mailbox))
        ->assertInertia(fn (Assert $page) => $page
            ->where('incomingEmails.data.0.attachments.0.filename', 'terv.docx')
            ->missing('incomingEmails.data.0.attachments.0.path'));
});

test('the incoming page flags the agent replies waiting for approval', function () {
    $email = IncomingEmail::factory()->create();
    OutgoingEmail::factory()->create([
        'mailbox_id' => $email->mailbox_id,
        'incoming_email_id' => $email->id,
        'body_text' => 'Javítottuk.',
    ]);

    // The row only flags that a reply is waiting; its text belongs to the
    // conversation the row opens, so it stays out of the list payload.
    $this->actingAs(User::factory()->create())
        ->get(route('mailboxes.incoming', $email->mailbox))
        ->assertInertia(fn (Assert $page) => $page
            ->where('incomingEmails.data.0.replies.0.status', 'draft')
            ->missing('incomingEmails.data.0.replies.0.body_text')
            ->missing('incomingEmails.data.0.body_text'));
});

test('the fetch action downloads mail through the service', function () {
    $mailbox = Mailbox::factory()->create();

    $this->mock(MailboxService::class)
        ->shouldReceive('fetchIncoming')
        ->once()
        ->withArgs(fn (Mailbox $given) => $given->is($mailbox))
        ->andReturn(2);

    $response = $this->actingAs(User::factory()->create())
        ->from(route('mailboxes.incoming', $mailbox))
        ->post(route('mailboxes.fetch', $mailbox))
        ->assertRedirect(route('mailboxes.incoming', $mailbox));

    assertToast($response, '2 új levél letöltve.');
});

test('the fetch action reports a connection failure instead of crashing', function () {
    $mailbox = Mailbox::factory()->create();

    $this->mock(MailboxService::class)
        ->shouldReceive('fetchIncoming')
        ->once()
        ->andThrow(new RuntimeException('connection refused'));

    $response = $this->actingAs(User::factory()->create())
        ->from(route('mailboxes.incoming', $mailbox))
        ->post(route('mailboxes.fetch', $mailbox))
        ->assertRedirect(route('mailboxes.incoming', $mailbox));

    assertToast($response, 'connection refused', 'error');
});
