<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Projects Directory
    |--------------------------------------------------------------------------
    |
    | Absolute path, as seen by the PHP/queue process, to the directory that
    | holds the projects this tool develops. Each immediate subdirectory is
    | treated as a single project that claude prompts are run against.
    |
    */

    'projects_path' => env('DEVELOPER_TOOL_PROJECTS_PATH', '/projects'),

    /*
    |--------------------------------------------------------------------------
    | System Project
    |--------------------------------------------------------------------------
    |
    | The name (and directory, under projects_path) of the permanent "system"
    | project. It is seeded automatically, flagged `is_system`, and cannot be
    | deleted. Every run with no project of its own falls back to it: a
    | project-less run-agent prompt, a mailbox without a project, or a context
    | whose own project was deleted. This is the orchestrator's home base — e.g.
    | where the project manager lands when asked (by mail) to create a project.
    |
    */

    'system_project' => env('DEVELOPER_TOOL_SYSTEM_PROJECT', 'system'),

    /*
    |--------------------------------------------------------------------------
    | Projects Directory — Host View
    |--------------------------------------------------------------------------
    |
    | The same projects directory as the HOST docker daemon resolves it. The
    | queue worker runs inside a container, so when it hands the daemon a
    | bind-mount source for a project (the sandbox sidecar's /workspace mount),
    | that path must be the host's view, not the container's `projects_path`.
    | Only needed with the sandbox; null falls back to projects_path.
    |
    */

    'projects_host_path' => env('DEVELOPER_TOOL_PROJECTS_HOST_PATH'),

    /*
    |--------------------------------------------------------------------------
    | Clone Timeout
    |--------------------------------------------------------------------------
    |
    | Maximum number of seconds a background `git clone` may run when creating
    | a project from a git link before it is aborted.
    |
    */

    'clone_timeout' => (int) env('DEVELOPER_TOOL_CLONE_TIMEOUT', 900),

    /*
    |--------------------------------------------------------------------------
    | Agents Directory
    |--------------------------------------------------------------------------
    |
    | Absolute path to the directory holding the Claude Code agent definitions
    | (`*.md` files with YAML front matter). The AgentSeeder reads every file
    | here through the MarkdownFileReader and upserts it into the agents table.
    |
    */

    'agents_path' => env('DEVELOPER_TOOL_AGENTS_PATH', base_path('.claude/agents')),

    /*
    |--------------------------------------------------------------------------
    | Mailbox Passwords
    |--------------------------------------------------------------------------
    |
    | The agent mailboxes the MailboxSeeder creates, keyed by e-mail address,
    | with their passwords from the environment. A mailbox without a password
    | is skipped by the seeder.
    |
    */

    'mailbox_passwords' => [
        'molitor.istvan.aiagent1@dh.hu' => env('MAILBOX_AIAGENT1_PASSWORD'),
        'molitor.istvan.aiagent2@dh.hu' => env('MAILBOX_AIAGENT2_PASSWORD'),
        'molitor.istvan.aiagent3@dh.hu' => env('MAILBOX_AIAGENT3_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mailbox Server Host
    |--------------------------------------------------------------------------
    |
    | The IMAP and SMTP host the MailboxSeeder assigns to every agent mailbox.
    | Without it the seeder creates no mailboxes.
    |
    */

    'mailbox_server_host' => env('MAILBOX_SERVER_HOST'),

    /*
    |--------------------------------------------------------------------------
    | Mailbox Fetch Schedule
    |--------------------------------------------------------------------------
    |
    | Once a day, at this time (HH:MM in the given timezone), the scheduler runs
    | `mailboxes:fetch` to download the new messages of every active mailbox.
    |
    */

    'mailbox_fetch_time' => env('DEVELOPER_TOOL_MAILBOX_FETCH_TIME', '06:00'),

    'mailbox_fetch_timezone' => env('DEVELOPER_TOOL_MAILBOX_FETCH_TIMEZONE', 'Europe/Budapest'),

    /*
    |--------------------------------------------------------------------------
    | Scheduled Tasks Timezone
    |--------------------------------------------------------------------------
    |
    | The timezone each scheduled task's cron expression is evaluated against
    | when `scheduled-tasks:run` decides which tasks are due. The occurrence
    | timestamps (last_run_at) are stored in UTC.
    |
    */

    'scheduled_tasks_timezone' => env('DEVELOPER_TOOL_SCHEDULED_TASKS_TIMEZONE', 'Europe/Budapest'),

    /*
    |--------------------------------------------------------------------------
    | Claude CLI
    |--------------------------------------------------------------------------
    |
    | Configuration for the headless `claude -p` runs. "skip_permissions" runs
    | claude with --dangerously-skip-permissions so it can edit project files
    | autonomously (there is no interactive prompt to answer in -p mode).
    | "home" is exported as HOME so claude finds its mounted credentials.
    |
    */

    'claude' => [
        'binary' => env('DEVELOPER_TOOL_CLAUDE_BIN', 'claude'),
        'skip_permissions' => env('DEVELOPER_TOOL_CLAUDE_SKIP_PERMISSIONS', true),
        'timeout' => (int) env('DEVELOPER_TOOL_CLAUDE_TIMEOUT', 1800),
        'home' => env('DEVELOPER_TOOL_CLAUDE_HOME'),
        // When set, claude reads its config (and account/credentials) from this
        // directory instead of $HOME/.claude — the way to point the headless runs
        // at a specific account (e.g. the dh.hu team login in ~/.claude-dh).
        'config_dir' => env('DEVELOPER_TOOL_CLAUDE_CONFIG_DIR') ?: env('CLAUDE_CONFIG_DIR'),
        // The NAME of the Docker container the non-sandboxed claude runs in (the
        // queue worker). Shown on the project page so you know where to
        // `docker exec` (e.g. to re-login). It is the real container name — not a
        // compose service — so the displayed command works from any directory and
        // regardless of the compose file name (e.g. compose.prod.yaml on the test
        // server, where this is `developer-tool-laravel.test-1`). With the sandbox
        // on, each project runs claude in its own `sandbox-<slug>` sidecar
        // instead, so this is not used.
        'container' => env('DEVELOPER_TOOL_CLAUDE_CONTAINER', 'developer-tool-queue-1'),
        // The Docker named volume that holds the shared claude login/config
        // (mounted at /home/sail/.claude in the web+queue containers). Every
        // sandbox sidecar mounts THIS SAME volume at /claude-config, so all runs
        // share one live, self-refreshing login instead of a per-project copy.
        // Copying is unsafe: the OAuth refresh token is single-use and rotates,
        // so a copied login's first refresh invalidates the token every later
        // seed still holds — leaving freshly created projects logged out. Sharing
        // the one volume keeps a single token holder (safe because runs are
        // serial, never concurrent). Must match compose.yaml's `claude-config`
        // volume: `<compose-project>_claude-config`.
        'config_volume' => env('DEVELOPER_TOOL_CLAUDE_CONFIG_VOLUME', 'developer-tool_claude-config'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Project Sandbox
    |--------------------------------------------------------------------------
    |
    | Per-project Docker isolation for the `claude -p` runs. When disabled
    | (the default) runs happen the current way — directly in the queue
    | container — and nothing below takes effect. See plan.md for the design.
    |
    | state_path / state_host_path mirror projects_path / projects_host_path:
    | the developer-tool keeps a per-project state directory (the generated
    | compose overlay + the seeded claude login) that the project container
    | never sees. "state_path" is the queue container's view (where the PHP
    | code reads/writes the files); "state_host_path" is the host daemon's
    | view, used inside generated bind-mount sources.
    |
    | mcp_base_url is the URL the sidecar reaches the control-plane's HTTP MCP
    | endpoint at (e.g. http://host.docker.internal:80). There is no service
    | discovery — every run is handed this value explicitly.
    |
    */

    'sandbox' => [
        'enabled' => (bool) env('DEVELOPER_TOOL_SANDBOX_ENABLED', true),
        'runner_image' => env('DEVELOPER_TOOL_SANDBOX_RUNNER_IMAGE', 'project-runner:latest'),
        'state_path' => env('DEVELOPER_TOOL_SANDBOX_STATE_PATH', '/sandbox-state'),
        'state_host_path' => env('DEVELOPER_TOOL_SANDBOX_STATE_HOST_PATH'),
        'mcp_base_url' => env('DEVELOPER_TOOL_SANDBOX_MCP_BASE_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Project App Run Environment
    |--------------------------------------------------------------------------
    |
    | Makes every generated project runnable with Docker. The platform owns the
    | deterministic pieces: it allocates a conflict-free host "app_port" per
    | project (from port_range), writes the run CONVENTION into the project's
    | CLAUDE.md, and (on generation) opens a DevOps task to build the actual run
    | environment. The DevOps agent authors the Dockerfile/compose/run.sh for the
    | project's real stack — the platform never guesses a stack.
    |
    | The contract the convention pins (so the UI "Run" button works for ANY
    | stack): the project ships an executable ./run.sh at its root supporting
    | `up` / `down` / `status`; the app is published on the host port given in the
    | APP_PORT env; and any bind-mount SOURCE uses ${DT_PROJECT_PATH:-.} so the
    | same run.sh works whether a developer runs it from the host (.) or the
    | platform runs it from the queue worker (which passes the host-view path).
    |
    | shared_network is the control-plane's docker network; the DevOps agent may
    | join it (external) to reach the shared `mysql` with the project's proj_*
    | credentials already in .env, or stand up its own database — its choice.
    |
    */

    'run' => [
        'enabled' => (bool) env('DEVELOPER_TOOL_RUN_ENABLED', true),
        // Inclusive [min, max] host-port range the allocator draws from.
        'port_range' => [
            (int) env('DEVELOPER_TOOL_RUN_PORT_MIN', 8100),
            (int) env('DEVELOPER_TOOL_RUN_PORT_MAX', 8999),
        ],
        // The control-plane docker network a project's app can join (external) to
        // reach the shared `mysql`. Must match compose.yaml's `sail` network name:
        // `<compose-project>_sail`.
        'shared_network' => env('DEVELOPER_TOOL_RUN_SHARED_NETWORK', 'developer-tool_sail'),
        // The agent the "build a run environment" task is assigned to.
        'agent' => env('DEVELOPER_TOOL_RUN_AGENT', 'devops'),
        // The run entrypoint the platform invokes in the project directory.
        'script' => env('DEVELOPER_TOOL_RUN_SCRIPT', 'run.sh'),

        // Public access to a running project app. When a base domain is set, the
        // "Open app" link (and the reverse proxy) use a per-project subdomain
        // `<project-slug>.<base-domain>` instead of `http://localhost:<port>`
        // (which only works on the machine running docker). Unset locally, so the
        // link falls back to localhost; set on the test/prod server behind Caddy.
        'public_base_domain' => env('DEVELOPER_TOOL_PUBLIC_BASE_DOMAIN'),
        'public_scheme' => env('DEVELOPER_TOOL_PUBLIC_SCHEME', 'https'),
        // Where the platform writes the generated Caddy vhost file (one `import`ed
        // file listing every running project app). The queue worker's view of the
        // path; Caddy mounts the same directory and imports *.caddy from it. Unset
        // disables the whole public-proxy mechanism (local dev).
        'caddy_sites_path' => env('DEVELOPER_TOOL_CADDY_SITES_PATH'),
        // How Caddy reaches a project app: the apps publish on host ports, so
        // Caddy (a container) proxies to the host gateway on that port.
        'caddy_proxy_host' => env('DEVELOPER_TOOL_CADDY_PROXY_HOST', 'host.docker.internal'),
        // The Caddy container name the worker tells to reload after rewriting the
        // vhost file (`docker exec <name> caddy reload`).
        'caddy_container' => env('DEVELOPER_TOOL_CADDY_CONTAINER', 'developer-tool-caddy-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Stale Run Threshold
    |--------------------------------------------------------------------------
    |
    | Seconds a prompt run may sit in the queue (status "pending", not yet
    | picked up) before the UI flags it as stuck. A run still waiting after
    | this long usually means no queue worker is processing the jobs (or the
    | worker is overloaded), so the chat warns the user instead of spinning
    | forever. A running job is flagged once it outlives the claude timeout.
    |
    */

    'run_stale_after' => (int) env('DEVELOPER_TOOL_RUN_STALE_AFTER', 30),

];
