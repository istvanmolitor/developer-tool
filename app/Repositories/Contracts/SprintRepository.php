<?php

namespace App\Repositories\Contracts;

use App\Models\Project;
use App\Models\PromptRun;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\TaskChange;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Data access for {@see Sprint} rows.
 *
 * @extends Repository<Sprint>
 */
interface SprintRepository extends Repository
{
    /**
     * The project's sprints, newest first.
     *
     * @return Collection<int, Sprint>
     */
    public function forProject(Project $project): Collection;

    /**
     * The project's sprints, newest first, each with its task count
     * (`tasks_count`) — the sprints index.
     *
     * @return Collection<int, Sprint>
     */
    public function forProjectWithTaskCounts(Project $project): Collection;

    /**
     * The sprint's tasks as a sortable, paginated list for the detail view. Each
     * row carries its assignee (`agent`), plus two correlated-subquery columns:
     * `cost_usd` (the summed USD cost of the task's prompt runs) and `run_count`
     * (how many runs it had), and the sort-rank helpers `status_rank` /
     * `priority_rank`. `$sortColumn` is one of the real or aliased columns; the
     * query string is preserved across pages.
     *
     * @return LengthAwarePaginator<int, Task>
     */
    public function tasksPaginated(Sprint $sprint, string $sortColumn, string $sortDirection, int $perPage): LengthAwarePaginator;

    /**
     * The sprint's tasks with the minimal columns the analytics need
     * (id, title, status, agent_id, created_at), unsorted.
     *
     * @return Collection<int, Task>
     */
    public function tasksForStats(Sprint $sprint): Collection;

    /**
     * Every prompt run that worked on one of the sprint's tasks (reached through
     * the task's agent contexts), oldest first. Each hydrated with only the
     * columns the analytics need — no `prompt`/`output` — plus the context's
     * `agent_id` and `task_id` as extra attributes. The single source for the
     * cost, activity and agent aggregations.
     *
     * @return Collection<int, PromptRun>
     */
    public function runsForTimeline(Sprint $sprint): Collection;

    /**
     * The status-change log entries of the sprint's tasks, oldest first:
     * id, task_id, created_at and the `changes` map. The caller keeps only the
     * entries whose `changes` include a `status` transition (burndown + feed).
     *
     * @return Collection<int, TaskChange>
     */
    public function statusChanges(Sprint $sprint): Collection;
}
