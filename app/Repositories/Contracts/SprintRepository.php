<?php

namespace App\Repositories\Contracts;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\Task;
use Illuminate\Database\Eloquent\Collection;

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
     * The tasks that may be put into this sprint: every task already assigned to
     * it, every undated task (not time-boxed, so always selectable), plus the
     * project's tasks whose due date falls within the sprint's period
     * (start_date–end_date, either bound optional). Dated tasks outside the
     * period are excluded. Ordered by due date then id; only
     * id/title/status/due_date/sprint_id are hydrated.
     *
     * @return Collection<int, Task>
     */
    public function candidateTasks(Sprint $sprint): Collection;
}
