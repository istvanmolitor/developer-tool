<?php

namespace App\Console\Commands;

use App\Services\CaddySiteWriter;
use Illuminate\Console\Command;

/**
 * Rewrite the generated Caddy vhost file from the current set of running project
 * apps and reload Caddy. The start/stop jobs already do this on every change;
 * this command backfills after a deploy and reconciles drift (host reboot, an app
 * that crashed outside the buttons). A no-op when the public-proxy is not set up.
 */
class SyncProjectCaddySites extends Command
{
    protected $signature = 'projects:sync-caddy';

    protected $description = 'Újragenerálja a futó projekt-appok publikus Caddy vhost-jait és újratölti a Caddy-t.';

    public function handle(CaddySiteWriter $caddy): int
    {
        if (! config('developer-tool.run.public_base_domain') || ! config('developer-tool.run.caddy_sites_path')) {
            $this->info('A publikus projekt-proxy nincs beállítva (public_base_domain / caddy_sites_path), nincs mit szinkronizálni.');

            return self::SUCCESS;
        }

        $caddy->sync();

        $this->info('Kész — a futó projekt-appok Caddy vhost-jai frissítve.');

        return self::SUCCESS;
    }
}
