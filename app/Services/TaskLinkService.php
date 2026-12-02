<?php

namespace App\Services;

use App\Enums\TaskLinkType;
use App\Exceptions\TaskLinkException;
use App\Mcp\Servers\TaskServer;
use App\Models\Task;
use App\Models\TaskLink;
use App\Repositories\Contracts\TaskLinkRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * The single entry point for creating and removing task links.
 *
 * Linking is a task modification, so — like {@see TaskService} — it runs
 * through one service that enforces the rules (no self-link, same project, no
 * duplicate, no dependency cycle) and records who made the link. The blocking
 * gate ({@see isBlocked()}) is read from here too, so {@see TaskService} has a
 * single place to ask "may this task run yet?".
 */
class TaskLinkService
{
    public function __construct(
        private TaskLinkRepository $links,
    ) {}

    /**
     * Create a source → (type) → target link after checking every rule.
     *
     * @throws TaskLinkException when the link breaks a rule.
     */
    public function link(Task $source, Task $target, TaskLinkType $type): TaskLink
    {
        if ($source->id === $target->id) {
            throw TaskLinkException::selfLink();
        }

        if ($source->project_id !== $target->project_id) {
            throw TaskLinkException::crossProject();
        }

        if ($this->links->findBetween($source->id, $target->id, $type) !== null) {
            throw TaskLinkException::duplicate();
        }

        if ($type->isBlocking() && $this->wouldCreateCycle($source, $target, $type)) {
            throw TaskLinkException::cycle();
        }

        $userId = auth()->id();

        $link = new TaskLink([
            'source_task_id' => $source->id,
            'target_task_id' => $target->id,
            'type' => $type,
            'created_by_user_id' => $userId,
            'created_by_agent_id' => $userId === null ? TaskServer::currentAgentId() : null,
        ]);

        $link = $this->links->save($link);

        $link->setRelation('source', $source);
        $link->setRelation('target', $target);

        return $link;
    }

    /**
     * Remove a link.
     */
    public function unlink(TaskLink $link): void
    {
        $this->links->delete($link);
    }

    /**
     * Whether the task is held back from running by an unfinished blocker.
     */
    public function isBlocked(Task $task): bool
    {
        return $this->links->unfinishedBlockersOf($task)->isNotEmpty();
    }

    /**
     * The unfinished tasks that currently hold back the given task's run.
     *
     * @return Collection<int, Task>
     */
    public function unfinishedBlockersOf(Task $task): Collection
    {
        return $this->links->unfinishedBlockersOf($task);
    }

    /**
     * Tasks whose run waits on the given task (so completing it may free them).
     *
     * @return Collection<int, Task>
     */
    public function tasksWaitingOn(Task $task): Collection
    {
        return $this->links->tasksWaitingOn($task);
    }

    /**
     * Would adding this blocking link make a task transitively wait for itself?
     *
     * The new link adds one "waiter waits for waitee" edge to the blocking
     * graph. It closes a cycle exactly when the waitee can already reach the
     * waiter by following existing wait-for edges.
     */
    private function wouldCreateCycle(Task $source, Task $target, TaskLinkType $type): bool
    {
        // Normalise the new edge to (waiter → waitee) in the wait-for graph.
        [$waiter, $waitee] = $type->sourceWaitsForTarget()
            ? [$source->id, $target->id]   // depends_on: source waits for target
            : [$target->id, $source->id];  // blocks: target waits for source

        if ($waiter === $waitee) {
            return true;
        }

        $visited = [];
        $frontier = [$waitee];

        while ($frontier !== []) {
            $current = array_pop($frontier);

            if ($current === $waiter) {
                return true;
            }

            if (isset($visited[$current])) {
                continue;
            }

            $visited[$current] = true;

            foreach ($this->links->blockerIdsOf($current) as $next) {
                if (! isset($visited[$next])) {
                    $frontier[] = $next;
                }
            }
        }

        return false;
    }
}
