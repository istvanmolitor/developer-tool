<?php

namespace App\Repositories\Contracts;

use App\Models\Agent;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data access for {@see Task} rows.
 *
 * Tasks are also reached as children of a project (`$project->tasks()`); those
 * relationship-scoped reads/writes stay on the relation. This repository owns
 * the top-level task lookups.
 *
 * @extends Repository<Task>
 */
interface TaskRepository extends Repository
{
    /**
     * An agent's open tasks (optionally within one project), ordered
     * in-progress-then-todo, then by priority and position.
     *
     * @return Collection<int, Task>
     */
    public function openForAgent(Agent $agent, ?Project $project = null): Collection;

    /**
     * A single task with the full relationship graph used by the task detail
     * MCP tool (project, agent, comments, changes and attachments with authors).
     */
    public function findWithDetails(int|string $id): ?Task;

    /**
     * A single task for the get-task-focus MCP tool: the task's definition plus
     * project, agent, attachments and links — but NOT the growing comment history
     * or change log. Keeps the focused view small and non-growing.
     */
    public function findForFocus(int|string $id): ?Task;

    /**
     * Lightweight task lookup within one project for the task-picker modal:
     * a free-text title match, one task optionally excluded, newest first,
     * capped at $limit. Only id/title/status are hydrated.
     *
     * @return Collection<int, Task>
     */
    public function searchWithinProject(Project $project, string $term, ?int $excludeId, int $limit): Collection;

    /**
     * The execution queue: auto_run todo/done tasks that are not held and not
     * blocked, across all projects, in priority order (then oldest first) —
     * paginated for the task queue view.
     *
     * @return LengthAwarePaginator<int, Task>
     */
    public function executionQueue(int $perPage): LengthAwarePaginator;

    /**
     * The next task the serial processor should run: the highest-priority
     * execution-queue task that also has an assigned agent (so it can run),
     * with its project and agent loaded. Null when nothing is runnable.
     */
    public function nextInQueue(): ?Task;

    /**
     * Whether any task is currently held (actively being worked) — the serial
     * processor's "the system is busy" check.
     */
    public function hasHeldTask(): bool;

    /**
     * Release every task that is held but has no pending/running run behind it
     * (a hold that outlived its run — a missed onRunFinished). Returns how many
     * were freed. Self-healing so the queue never stalls on a leaked hold.
     */
    public function releaseStaleHolds(): int;

    /**
     * The task the system is currently working on (held by an agent), with its
     * agent and project loaded — for display. Null when the system is idle.
     */
    public function heldTask(): ?Task;

    /**
     * How many tasks exist in total, and how many are in progress — the
     * dashboard's task stat box.
     *
     * @return array{total: int, in_progress: int}
     */
    public function dashboardCounts(): array;
}
