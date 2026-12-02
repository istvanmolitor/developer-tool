<?php

namespace App\Repositories\Contracts;

use App\Models\ScheduledTask;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data access for {@see ScheduledTask} rows.
 *
 * @extends Repository<ScheduledTask>
 */
interface ScheduledTaskRepository extends Repository
{
    /**
     * Every scheduled task, alphabetical, with its agent and project — the index.
     *
     * @return Collection<int, ScheduledTask>
     */
    public function allForIndex(): Collection;

    /**
     * The tasks the scheduler may fire: active, with both an agent and a project
     * still assigned, their agent and project eager-loaded.
     *
     * @return Collection<int, ScheduledTask>
     */
    public function due(): Collection;
}
