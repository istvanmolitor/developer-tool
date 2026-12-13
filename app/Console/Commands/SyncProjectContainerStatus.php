<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Sandbox\ProjectSandbox;
use Illuminate\Console\Command;

/**
 * Re-query the real running state of every provisioned sandbox and store it on
 * its project. This catches containers that went down independently of the
 * start/stop buttons — a crash, a host reboot, a manual `docker stop` — so the
 * stored status does not drift from reality (plan.md II./7.2, point 2).
 */
class SyncProjectContainerStatus extends Command
{
    protected $signature = 'projects:sync-container-status';

    protected $description = 'Frissíti minden projekt sandbox-konténerének tárolt állapotát a docker daemon alapján.';

    public function handle(ProjectSandbox $sandbox): int
    {
        if (! config('developer-tool.sandbox.enabled')) {
            $this->info('A projekt-sandbox nincs bekapcsolva, nincs mit szinkronizálni.');

            return self::SUCCESS;
        }

        $checked = 0;

        Project::query()->each(function (Project $project) use ($sandbox, &$checked): void {
            if (! $sandbox->isProvisioned($project)) {
                return;
            }

            $status = $sandbox->syncStatus($project);
            $checked++;

            $this->line("  {$project->name}: {$status->value}");
        });

        $this->info("Kész — {$checked} sandbox-konténer állapota frissítve.");

        return self::SUCCESS;
    }
}
