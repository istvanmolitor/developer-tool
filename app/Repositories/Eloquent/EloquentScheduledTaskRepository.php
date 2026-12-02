<?php

namespace App\Repositories\Eloquent;

use App\Models\ScheduledTask;
use App\Repositories\Contracts\ScheduledTaskRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends EloquentRepository<ScheduledTask>
 */
class EloquentScheduledTaskRepository extends EloquentRepository implements ScheduledTaskRepository
{
    protected function model(): string
    {
        return ScheduledTask::class;
    }

    public function allForIndex(): Collection
    {
        return $this->newQuery()
            ->with(['agent:id,name,avatar_path,updated_at', 'project:id,name'])
            ->orderBy('name')
            ->get();
    }

    public function due(): Collection
    {
        return $this->newQuery()
            ->where('is_active', true)
            ->whereNotNull('project_id')
            ->whereNotNull('agent_id')
            ->with(['agent', 'project'])
            ->orderBy('id')
            ->get();
    }
}
