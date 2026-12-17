<?php

namespace App\Repositories\Contracts;

use App\Models\Project;
use App\Models\Sprint;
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
}
