<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Repositories\Contracts\PromptRepository;

class TaskPromptBuilder
{
    /**
     * Slug of the prompt that hands a task to its agent.
     */
    private const PROMPT_SLUG = 'task-assignment';

    /**
     * Slug of its closing block for an agent that has a mailbox.
     */
    private const MAIL_CLOSING_SLUG = 'task-assignment-mail-closing';

    public function __construct(private PromptRepository $prompts) {}

    /**
     * Build the prompt that hands the task to its agent. The prompt only names the
     * task (id + project) and tells the agent to read its full context through the
     * tasks MCP `get-task` tool — the task's title, description, history, change log
     * and attachments all come from there, so this prompt stays minimal.
     *
     * The text lives in the prompts table (see the `PromptSeeder`), so it can be
     * edited without a deploy; this builder only fills in its placeholders.
     *
     * Its closing paragraph is the runtime guard against hand-off loops: a run is
     * started automatically whenever a task is reassigned to another agent, so the
     * agent is reminded to hand off only with real next work, forward in the chain,
     * and to break out to the project manager instead of bouncing a task back and
     * forth. This reaches every auto-run uniformly without touching agent prompts.
     */
    public function build(Project $project, Task $task): string
    {
        return $this->prompts->bySlugOrFail(self::PROMPT_SLUG)->render([
            'task_id' => $task->id,
            'project_name' => $project->name,
            'mail_closing' => $this->closingMailBlock($task),
        ]);
    }

    /**
     * The reminder to report the result back to the customer, for an agent a mailbox
     * is assigned to. Such an agent closes tasks that were born from an e-mail, and
     * the sender is waiting for an answer; the `send-email` tool it gets from that
     * mailbox assignment is the way to send one.
     *
     * An agent a mailbox is assigned to needs this in the run itself: the agent's own
     * system prompt saying so is not enough — what the run is actually told to do is
     * what gets done.
     *
     * Empty for every other agent, which drops the placeholder's line entirely.
     */
    private function closingMailBlock(Task $task): string
    {
        if ($task->agent?->mailboxes()->exists() !== true) {
            return '';
        }

        return $this->prompts->bySlugOrFail(self::MAIL_CLOSING_SLUG)->render();
    }
}
