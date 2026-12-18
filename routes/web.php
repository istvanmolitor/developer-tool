<?php

use App\Http\Controllers\AgentContextController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AllTasksController;
use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\IncomingEmailController;
use App\Http\Controllers\MailAddressController;
use App\Http\Controllers\MailboxController;
use App\Http\Controllers\McpToolCallController;
use App\Http\Controllers\OutgoingEmailController;
use App\Http\Controllers\ProjectAttachmentController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PromptController;
use App\Http\Controllers\PromptRunController;
use App\Http\Controllers\PublicQuestionnaireController;
use App\Http\Controllers\QuestionnaireController;
use App\Http\Controllers\ScheduledTaskController;
use App\Http\Controllers\ScheduledTaskRunController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SprintController;
use App\Http\Controllers\SprintTaskController;
use App\Http\Controllers\StackController;
use App\Http\Controllers\TaskAttachmentController;
use App\Http\Controllers\TaskChangeController;
use App\Http\Controllers\TaskCommentController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskLinkController;
use App\Http\Controllers\TaskQueueController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

// Public questionnaire fill-in form, reached through the token link e-mailed to the
// recipient. No auth middleware: an external recipient opens it with the token
// alone; a questionnaire addressed to a known user is guarded in the controller
// (it requires that user to be logged in).
Route::get('q/{questionnaire:token}', [PublicQuestionnaireController::class, 'show'])->name('questionnaire.fill');
Route::patch('q/{questionnaire:token}', [PublicQuestionnaireController::class, 'save'])->name('questionnaire.save');
Route::post('q/{questionnaire:token}/submit', [PublicQuestionnaireController::class, 'submit'])->name('questionnaire.submit');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Every task across all projects: filterable, sortable, paginated.
    Route::get('tasks', [AllTasksController::class, 'index'])->name('tasks.index');

    // Questionnaires an agent sent to collect answers: review the submitted
    // answers and approve them (which hands them to the sending agent).
    Route::get('questionnaires', [QuestionnaireController::class, 'index'])->name('questionnaires.index');
    Route::get('questionnaires/{questionnaire}', [QuestionnaireController::class, 'show'])->name('questionnaires.show');
    // Fill a questionnaire in-app as a logged-in user, instead of the token link
    // e-mailed to the recipient (needs no sending-agent mailbox).
    Route::get('questionnaires/{questionnaire}/fill', [QuestionnaireController::class, 'fill'])->name('questionnaires.fill');
    Route::patch('questionnaires/{questionnaire}/fill', [QuestionnaireController::class, 'saveFill'])->name('questionnaires.fill.save');
    Route::post('questionnaires/{questionnaire}/fill/submit', [QuestionnaireController::class, 'submitFill'])->name('questionnaires.fill.submit');
    Route::post('questionnaires/{questionnaire}/resend', [QuestionnaireController::class, 'resend'])->name('questionnaires.resend');
    Route::post('questionnaires/{questionnaire}/approve', [QuestionnaireController::class, 'approve'])->name('questionnaires.approve');

    // Feladatok végrehajtási sorrendben (egyelőre időrendben), lapozva.
    Route::get('tasks/queue', [TaskQueueController::class, 'index'])->name('tasks.queue');

    // Global Elasticsearch search over tasks, docs, prompts, messages, mails and comments.
    Route::get('search', [SearchController::class, 'index'])->name('search.index');
    Route::get('search/suggest', [SearchController::class, 'suggest'])->name('search.suggest');

    // Analysis hub: a tiled landing page linking the read-only insight
    // surfaces (prompt runs, MCP calls, contexts), kept out of settings.
    Route::get('analysis', AnalysisController::class)->name('analysis.index');

    // Application-wide settings (key-value store), presented as tabs. The bare
    // "/app-settings" lands on the run-control tab; cost limits live on their
    // own tab, and the prompts below round out the settings section.
    Route::get('app-settings', [SettingController::class, 'edit'])->name('app-settings.edit');
    Route::patch('app-settings', [SettingController::class, 'update'])->name('app-settings.update');
    Route::get('app-settings/costs', [SettingController::class, 'editCosts'])->name('app-settings.costs.edit');
    Route::patch('app-settings/costs', [SettingController::class, 'updateCosts'])->name('app-settings.costs.update');
    Route::get('app-settings/claude', [SettingController::class, 'claude'])->name('app-settings.claude');

    // The prompts the app sends to its agents: listed and editable, reached as a
    // tab under the settings. Each one is looked up by its slug from the code,
    // so they are only edited, never added or removed here.
    Route::resource('prompts', PromptController::class)->only(['index', 'edit', 'update']);

    // Every prompt run: filterable, sortable, paginated. The pause switch lives
    // in the settings.
    Route::get('prompt-runs', [PromptRunController::class, 'index'])->name('prompt-runs.index');
    // The run's answer, fetched by the details modal — the list itself never
    // carries the output, which can be megabytes long.
    Route::get('prompt-runs/{promptRun}', [PromptRunController::class, 'show'])->name('prompt-runs.show');

    // Every MCP tool call the agents (and Claude Code) made: filterable,
    // sortable, paginated. The large result body is fetched per row by the
    // details modal, not carried in the list.
    Route::get('mcp-tool-calls', [McpToolCallController::class, 'index'])->name('mcp-tool-calls.index');
    Route::get('mcp-tool-calls/{mcpToolCall}', [McpToolCallController::class, 'show'])->name('mcp-tool-calls.show');
    // The call's large fields (arguments, result, error) as JSON for inline,
    // on-demand expansion — e.g. the context timeline's collapsible calls.
    Route::get('mcp-tool-calls/{mcpToolCall}/details', [McpToolCallController::class, 'details'])->name('mcp-tool-calls.details');

    // Every scheduled-task firing: which task fired, the prompt run it queued and
    // when. A read-only log, newest first, paginated.
    Route::get('scheduled-task-runs', [ScheduledTaskRunController::class, 'index'])->name('scheduled-task-runs.index');

    // Refresh the agents from their definition files on disk.
    Route::post('agents/sync', [AgentController::class, 'sync'])->name('agents.sync');
    Route::get('agents/{agent}/profile', [AgentController::class, 'profile'])->name('agents.profile');
    // The agent's profile picture, served from the private disk.
    Route::get('agents/{agent}/avatar', [AgentController::class, 'avatar'])->name('agents.avatar');
    Route::get('agents/{agent}/tasks', [AgentController::class, 'tasks'])->name('agents.tasks');
    Route::get('agents/{agent}/messages', [AgentController::class, 'messages'])->name('agents.messages');
    Route::resource('agents', AgentController::class);

    Route::resource('scheduled-tasks', ScheduledTaskController::class)->except(['show']);

    Route::resource('mailboxes', MailboxController::class);
    // The mailbox's incoming and outgoing mail, each on its own page.
    Route::get('mailboxes/{mailbox}/incoming', [MailboxController::class, 'incoming'])->name('mailboxes.incoming');
    Route::get('mailboxes/{mailbox}/outgoing', [MailboxController::class, 'outgoing'])->name('mailboxes.outgoing');
    // Empty the mailbox: delete every incoming message from the server and the stored copies.
    Route::delete('mailboxes/{mailbox}/incoming', [MailboxController::class, 'destroyIncoming'])->name('mailboxes.destroyIncoming');
    // Download the mailbox's new messages from its IMAP server.
    Route::post('mailboxes/{mailbox}/fetch', [MailboxController::class, 'fetch'])->name('mailboxes.fetch');
    Route::resource('mailboxes.emails', IncomingEmailController::class)
        ->only('destroy')
        ->parameters(['emails' => 'incomingEmail'])
        ->scoped();
    // Hand the message to the mailbox's agent as a prompt on the mailbox's project.
    Route::post('mailboxes/{mailbox}/emails/{incomingEmail}/read', [IncomingEmailController::class, 'read'])
        ->scopeBindings()
        ->name('mailboxes.emails.read');
    Route::get('mailboxes/{mailbox}/emails/{incomingEmail}/attachments/{attachment}', [IncomingEmailController::class, 'downloadAttachment'])
        ->scopeBindings()
        ->name('mailboxes.emails.attachments.download');
    // Compose and send a new message from the mailbox (with attachments).
    Route::get('mailboxes/{mailbox}/compose', [OutgoingEmailController::class, 'create'])->name('mailboxes.compose');
    Route::post('mailboxes/{mailbox}/compose', [OutgoingEmailController::class, 'store'])->name('mailboxes.compose.store');
    // Approve (send) or discard a reply the mailbox's agent wrote.
    Route::post('mailboxes/{mailbox}/replies/{outgoingEmail}/send', [OutgoingEmailController::class, 'send'])
        ->scopeBindings()
        ->name('mailboxes.replies.send');
    Route::delete('mailboxes/{mailbox}/replies/{outgoingEmail}', [OutgoingEmailController::class, 'destroy'])
        ->scopeBindings()
        ->name('mailboxes.replies.destroy');

    // Addresses seen in incoming and outgoing mail, with a per-address conversation.
    Route::resource('mail-addresses', MailAddressController::class)
        ->parameters(['mail-addresses' => 'mailAddress']);

    // Reusable technology-stack presets, assigned to projects.
    Route::resource('stacks', StackController::class)->except(['show']);

    Route::resource('projects', ProjectController::class);
    // Start / stop the project's sandbox sidecar container (queued; plan.md II./7.1).
    Route::post('projects/{project}/sandbox/start', [ProjectController::class, 'startSandbox'])
        ->name('projects.sandbox.start');
    Route::post('projects/{project}/sandbox/stop', [ProjectController::class, 'stopSandbox'])
        ->name('projects.sandbox.stop');
    // Start / stop the project's runnable application (queued; the DevOps agent's
    // run.sh drives the real docker work on the queue tier).
    Route::post('projects/{project}/app/start', [ProjectController::class, 'runApp'])
        ->name('projects.app.start');
    Route::post('projects/{project}/app/stop', [ProjectController::class, 'stopApp'])
        ->name('projects.app.stop');
    Route::get('projects/{project}/prompts', [ProjectController::class, 'prompts'])->name('projects.prompts');
    Route::post('projects/{project}/runs', [PromptRunController::class, 'store'])->name('projects.runs.store');
    // Every context (claude conversation): filterable, sortable, paginated. The
    // runs of a single context are fetched per row by the details modal.
    Route::get('agent-contexts', [AgentContextController::class, 'index'])->name('agent-contexts.index');
    Route::get('agent-contexts/{agentContext}', [AgentContextController::class, 'show'])->name('agent-contexts.show');
    // Start a new chat context (fresh claude session) from an existing one.
    Route::post('agent-contexts/{agentContext}/new', [AgentContextController::class, 'store'])->name('agent-contexts.store');

    // Reload the project's docs folder into the database.
    Route::post('projects/{project}/documents/sync', [DocumentController::class, 'sync'])
        ->name('projects.documents.sync');
    // Download the project's full document as a single PDF.
    Route::get('projects/{project}/documents/pdf', [DocumentController::class, 'pdf'])
        ->name('projects.documents.pdf');
    Route::resource('projects.documents', DocumentController::class)->scoped();

    // Files stored for the project, and reloading its attachments folder.
    Route::get('projects/{project}/attachments', [ProjectAttachmentController::class, 'index'])
        ->name('projects.attachments.index');
    Route::post('projects/{project}/attachments', [ProjectAttachmentController::class, 'store'])
        ->name('projects.attachments.store');
    Route::post('projects/{project}/attachments/sync', [ProjectAttachmentController::class, 'sync'])
        ->name('projects.attachments.sync');
    // JSON endpoints for the chat attachment picker: list the project's files and
    // upload a new one without leaving the page.
    Route::get('projects/{project}/attachments/picker', [ProjectAttachmentController::class, 'picker'])
        ->name('projects.attachments.picker');
    Route::post('projects/{project}/attachments/picker', [ProjectAttachmentController::class, 'pickerUpload'])
        ->name('projects.attachments.picker.upload');
    Route::get('projects/{project}/attachments/{attachment}/download', [ProjectAttachmentController::class, 'download'])
        ->scopeBindings()
        ->name('projects.attachments.download');
    Route::delete('projects/{project}/attachments/{attachment}', [ProjectAttachmentController::class, 'destroy'])
        ->scopeBindings()
        ->name('projects.attachments.destroy');

    // Change log of the project's tasks (status, priority, type, assignee, due date).
    Route::get('projects/{project}/task-changes', [TaskChangeController::class, 'index'])
        ->name('projects.task-changes.index');
    // JSON task search for the task-picker modal. Declared before the resource
    // so `tasks/picker` isn't swallowed by the `tasks/{task}` show route.
    Route::get('projects/{project}/tasks/picker', [TaskController::class, 'picker'])
        ->name('projects.tasks.picker');
    // Sprints (time-boxed iterations) within a project; a task may optionally
    // belong to one. No show page — the index and the forms cover it.
    Route::resource('projects.sprints', SprintController::class)
        ->scoped()
        ->except(['show']);
    // The sprint detail area: four analytic views of one sprint (tasks,
    // timeline, economics, agents). The resource's `show` is replaced by these.
    Route::get('projects/{project}/sprints/{sprint}', [SprintController::class, 'show'])
        ->scopeBindings()
        ->name('projects.sprints.show');
    Route::get('projects/{project}/sprints/{sprint}/timeline', [SprintController::class, 'timeline'])
        ->scopeBindings()
        ->name('projects.sprints.timeline');
    Route::get('projects/{project}/sprints/{sprint}/economics', [SprintController::class, 'economics'])
        ->scopeBindings()
        ->name('projects.sprints.economics');
    Route::get('projects/{project}/sprints/{sprint}/agents', [SprintController::class, 'agents'])
        ->scopeBindings()
        ->name('projects.sprints.agents');
    // Dedicated full screen for assigning the project's tasks to a sprint: every
    // task (not just the period), searchable/paginated, per-row toggle + bulk.
    Route::get('projects/{project}/sprints/{sprint}/assign', [SprintTaskController::class, 'index'])
        ->scopeBindings()
        ->name('projects.sprints.assign');
    Route::patch('projects/{project}/sprints/{sprint}/assign', [SprintTaskController::class, 'update'])
        ->scopeBindings()
        ->name('projects.sprints.assign.update');
    Route::post('projects/{project}/sprints/{sprint}/assign/bulk', [SprintTaskController::class, 'bulk'])
        ->scopeBindings()
        ->name('projects.sprints.assign.bulk');

    Route::resource('projects.tasks', TaskController::class)->scoped();
    // Hand the task to its assigned agent as a prompt run on the task's project.
    Route::post('projects/{project}/tasks/{task}/run', [TaskController::class, 'run'])
        ->scopeBindings()
        ->name('projects.tasks.run');
    Route::post('projects/{project}/tasks/{task}/comments', [TaskCommentController::class, 'store'])
        ->scopeBindings()
        ->name('projects.tasks.comments.store');

    // Jira-style links between the project's tasks (depends on, blocks, …).
    Route::post('projects/{project}/tasks/{task}/links', [TaskLinkController::class, 'store'])
        ->scopeBindings()
        ->name('projects.tasks.links.store');
    // {link} isn't a child relation of the task (a task is a link's source OR
    // target), so this route resolves {link} on its own; the controller checks
    // that both the task belongs to the project and the link touches the task.
    Route::delete('projects/{project}/tasks/{task}/links/{link}', [TaskLinkController::class, 'destroy'])
        ->name('projects.tasks.links.destroy');

    // Files attached to a task, so an agent can reference them.
    Route::post('projects/{project}/tasks/{task}/attachments', [TaskAttachmentController::class, 'store'])
        ->scopeBindings()
        ->name('projects.tasks.attachments.store');
    Route::get('projects/{project}/tasks/{task}/attachments/{attachment}/download', [TaskAttachmentController::class, 'download'])
        ->scopeBindings()
        ->name('projects.tasks.attachments.download');
    Route::delete('projects/{project}/tasks/{task}/attachments/{attachment}', [TaskAttachmentController::class, 'destroy'])
        ->scopeBindings()
        ->name('projects.tasks.attachments.destroy');
});

require __DIR__.'/settings.php';
