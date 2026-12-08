<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--keep=14 : Ennyi legutóbbi mentés maradjon meg}';

    protected $description = 'A control plane (laravel) adatbázisának mentése gzip-elt mysqldump fájlba, régi mentések forgatásával.';

    public function handle(): int
    {
        $host = (string) config('database.connections.mysql.host');
        $port = (string) config('database.connections.mysql.port');
        $username = (string) config('database.connections.mysql.username');
        $password = (string) config('database.connections.mysql.password');
        $database = (string) config('database.connections.mysql.database');

        $dir = storage_path('app/backups');

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error("Nem sikerült létrehozni a mentési könyvtárat: {$dir}");

            return self::FAILURE;
        }

        $stamp = now()->format('Ymd-His');
        $file = $dir.'/'.$database.'-'.$stamp.'.sql.gz';

        $dump = sprintf(
            'mysqldump --single-transaction --routines --triggers --no-tablespaces '.
            '--host=%s --port=%s --user=%s %s | gzip > %s',
            escapeshellarg($host),
            escapeshellarg($port),
            escapeshellarg($username),
            escapeshellarg($database),
            escapeshellarg($file),
        );

        $result = Process::timeout(1800)
            ->env(['MYSQL_PWD' => $password])
            ->run($dump);

        if (! $result->successful() || ! is_file($file) || filesize($file) === 0) {
            @unlink($file);
            $this->error('A mentés sikertelen: '.trim($result->errorOutput() ?: $result->output()));

            return self::FAILURE;
        }

        $this->info('Mentés kész: '.$file.' ('.$this->humanSize((int) filesize($file)).')');

        $this->rotate($dir, $database.'-*.sql.gz', (int) $this->option('keep'));

        return self::SUCCESS;
    }

    /**
     * Keep only the newest $keep backups, delete the rest.
     */
    private function rotate(string $dir, string $pattern, int $keep): void
    {
        if ($keep < 1) {
            return;
        }

        $files = glob($dir.'/'.$pattern) ?: [];

        // Filenames carry a sortable Ymd-His stamp, so a plain sort is chronological.
        rsort($files);

        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }
    }

    private function humanSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 1).' '.$units[$i];
    }
}
