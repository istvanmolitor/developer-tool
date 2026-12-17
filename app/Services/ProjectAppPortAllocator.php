<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hands every project a stable, conflict-free host port for its application.
 *
 * The port is a PLATFORM concern, not an agent one: the UI publishes the app on
 * it, the run convention pins it (as APP_PORT), and two projects must never
 * collide — so the developer-tool allocates it, not the DevOps agent. Allocation
 * is idempotent (a project that already has a port keeps it) and draws the lowest
 * free value from the configured range, reusing gaps left by deleted projects.
 */
class ProjectAppPortAllocator
{
    /**
     * Ensure the project has an app port, allocating the lowest free one in range
     * if it does not. Returns the project's port. The read of taken ports and the
     * write are wrapped in a transaction with a row lock so two concurrent
     * allocations cannot pick the same port (the column's unique index is the
     * final backstop).
     */
    public function allocate(Project $project): int
    {
        if ($project->app_port !== null) {
            return $project->app_port;
        }

        [$min, $max] = $this->range();

        return DB::transaction(function () use ($project, $min, $max): int {
            $taken = Project::query()
                ->whereNotNull('app_port')
                ->lockForUpdate()
                ->pluck('app_port')
                ->all();

            $taken = array_flip($taken);

            for ($port = $min; $port <= $max; $port++) {
                if (! isset($taken[$port])) {
                    $project->forceFill(['app_port' => $port])->save();

                    return $port;
                }
            }

            throw new RuntimeException(
                "Nincs szabad app-port a(z) {$min}–{$max} tartományban.",
            );
        });
    }

    /**
     * The inclusive [min, max] port range, validated.
     *
     * @return array{0: int, 1: int}
     */
    private function range(): array
    {
        $range = (array) config('developer-tool.run.port_range', [8100, 8999]);
        $min = (int) ($range[0] ?? 8100);
        $max = (int) ($range[1] ?? 8999);

        if ($min < 1 || $max < $min) {
            throw new RuntimeException("Érvénytelen app-port tartomány: {$min}–{$max}.");
        }

        return [$min, $max];
    }
}
