<?php

namespace App\Console\Commands;

use App\Services\TaskService;
use Illuminate\Console\Command;

class ProcessTaskQueue extends Command
{
    protected $signature = 'tasks:process';

    protected $description = 'A végrehajtási sor feldolgozása: ha a rendszer szabad, elindítja a következő feladatot.';

    public function handle(TaskService $tasks): int
    {
        // A heartbeat biztonsági háló: elkapja a hidegindítást és az esetleg
        // elmaradt triggert. Ha a rendszer foglalt vagy nincs mit indítani, a
        // feldolgozó egyszerűen false-szal tér vissza.
        $started = $tasks->processQueue();

        $this->info($started ? 'Elindult a következő feladat.' : 'Nincs indítható feladat (vagy a rendszer foglalt).');

        return self::SUCCESS;
    }
}
