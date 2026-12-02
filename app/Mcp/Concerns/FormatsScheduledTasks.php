<?php

namespace App\Mcp\Concerns;

use App\Models\Agent;
use App\Models\Project;
use App\Models\ScheduledTask;
use App\Repositories\Contracts\AgentRepository;
use App\Repositories\Contracts\ProjectRepository;

trait FormatsScheduledTasks
{
    /**
     * Resolve a project by its name (preferred) or numeric id.
     */
    protected function resolveProject(string $project): ?Project
    {
        return app(ProjectRepository::class)->resolveByNameOrId($project);
    }

    /**
     * Resolve an agent by its name (preferred), slug or numeric id.
     */
    protected function resolveAgent(string $agent): ?Agent
    {
        return app(AgentRepository::class)->resolveByIdentifier($agent);
    }

    /**
     * Shape a scheduled task into a compact array for MCP responses.
     *
     * @return array<string, mixed>
     */
    protected function scheduledTaskToArray(ScheduledTask $task): array
    {
        return [
            'id' => $task->id,
            'name' => $task->name,
            'project' => $task->project?->name,
            'project_id' => $task->project_id,
            'agent' => $task->agent?->name,
            'agent_id' => $task->agent_id,
            'prompt' => $task->prompt,
            'cron_expression' => $task->cron_expression,
            'is_active' => $task->is_active,
            'last_run_at' => $task->last_run_at?->toIso8601String(),
            'created_at' => $task->created_at?->toIso8601String(),
            'updated_at' => $task->updated_at?->toIso8601String(),
        ];
    }
}
