<?php

use App\Http\Middleware\AuthenticateRunToken;
use App\Mcp\Servers\AgentServer;
use App\Mcp\Servers\AttachmentServer;
use App\Mcp\Servers\DocumentServer;
use App\Mcp\Servers\MailServer;
use App\Mcp\Servers\MessageServer;
use App\Mcp\Servers\ProjectServer;
use App\Mcp\Servers\QuestionnaireServer;
use App\Mcp\Servers\ScheduledTaskServer;
use App\Mcp\Servers\StackServer;
use App\Mcp\Servers\TaskServer;
use Laravel\Mcp\Facades\Mcp;

// Local (stdio) MCP server for task management. Start with:
//   php artisan mcp:start tasks
// Registered for Claude Code in .mcp.json; given to a prompt run — bound to that
// run — when the agent's tools opt into it (an `mcp__tasks__*` entry).
Mcp::local('tasks', TaskServer::class);

// Local (stdio) MCP server for managing scheduled tasks (project + agent + prompt
// on a cron recurrence). Start with:
//   php artisan mcp:start schedules
// Registered for Claude Code in .mcp.json; given to a prompt run only when the
// agent's tools opt into it (an `mcp__schedules__*` entry).
Mcp::local('schedules', ScheduledTaskServer::class);

// Local (stdio) MCP server that lets an agent answer the e-mail it was handed.
// Started per prompt run by ClaudePromptRunner with the run's id in its environment.
Mcp::local('mail', MailServer::class);

// Local (stdio) MCP server for handing prompts to the agents. Start with:
//   php artisan mcp:start agents
// Registered for Claude Code in .mcp.json; given to a prompt run only when the
// agent's tools opt into it (an `mcp__agents__*` entry), so only an orchestrator
// can start further agent runs.
Mcp::local('agents', AgentServer::class);

// Local (stdio) MCP server for messages between the agents of a project. Given to
// a prompt run — with the run's id in its environment — when the agent's tools opt
// into it (an `mcp__messages__*` entry); also registered in .mcp.json, where the
// acting agent and project are named per call.
Mcp::local('messages', MessageServer::class);

// Local (stdio) MCP server for creating projects. Start with:
//   php artisan mcp:start projects
// Registered for Claude Code in .mcp.json; given to a prompt run only when the
// agent's tools opt into it (an `mcp__projects__*` entry), so an ordinary agent
// cannot register further projects.
Mcp::local('projects', ProjectServer::class);

// Local (stdio) MCP server for managing the reusable technology-stack presets
// and assigning them to projects. Start with:
//   php artisan mcp:start stacks
// Registered for Claude Code in .mcp.json; given to a prompt run only when the
// agent's tools opt into it (an `mcp__stacks__*` entry) — the project-manager
// and the planner.
Mcp::local('stacks', StackServer::class);

// Local (stdio) MCP server for loading a project's written document into
// the database. Start with:
//   php artisan mcp:start docs
// Registered for Claude Code in .mcp.json; given to a prompt run only when the
// agent's tools opt into it (an `mcp__docs__*` entry), so the orchestrator can
// persist the docs it produced while ordinary agents cannot.
Mcp::local('docs', DocumentServer::class);

// Local (stdio) MCP server for storing attached files and binding them to tasks,
// so agents can reference the files. Start with:
//   php artisan mcp:start attachments
// Registered for Claude Code in .mcp.json; given to a prompt run only when the
// agent's tools opt into it (an `mcp__attachments__*` entry).
Mcp::local('attachments', AttachmentServer::class);

// Local (stdio) MCP server for questionnaires an agent sends to collect answers.
// Start with:
//   php artisan mcp:start questionnaires
// Registered for Claude Code in .mcp.json; given to a prompt run — bound to that
// run — when the agent's tools opt into it (an `mcp__questionnaires__*` entry),
// so the created questionnaire is attributed to the run's agent and project.
Mcp::local('questionnaires', QuestionnaireServer::class);

// Web (HTTP) transport for the same servers, used by the project sandbox: a
// container has no php/artisan to start a stdio server, so it reaches these
// endpoints instead, carrying a signed, scoped, expiring run token. Each route
// is guarded by AuthenticateRunToken, scoped to its own handle — the token must
// grant that very server (the HTTP mirror of the stdio opt-in in AgentMcpConfig).
// The stdio registrations above stay; the control-plane's own runs keep using them.
Mcp::web('mcp/tasks', TaskServer::class)->middleware(AuthenticateRunToken::class.':tasks');
Mcp::web('mcp/schedules', ScheduledTaskServer::class)->middleware(AuthenticateRunToken::class.':schedules');
Mcp::web('mcp/mail', MailServer::class)->middleware(AuthenticateRunToken::class.':mail');
Mcp::web('mcp/agents', AgentServer::class)->middleware(AuthenticateRunToken::class.':agents');
Mcp::web('mcp/messages', MessageServer::class)->middleware(AuthenticateRunToken::class.':messages');
Mcp::web('mcp/projects', ProjectServer::class)->middleware(AuthenticateRunToken::class.':projects');
Mcp::web('mcp/stacks', StackServer::class)->middleware(AuthenticateRunToken::class.':stacks');
Mcp::web('mcp/docs', DocumentServer::class)->middleware(AuthenticateRunToken::class.':docs');
Mcp::web('mcp/attachments', AttachmentServer::class)->middleware(AuthenticateRunToken::class.':attachments');
Mcp::web('mcp/questionnaires', QuestionnaireServer::class)->middleware(AuthenticateRunToken::class.':questionnaires');
