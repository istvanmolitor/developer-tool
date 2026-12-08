<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Gives every developed project its OWN, isolated MySQL database and a user
 * scoped to just that database, then writes those credentials into the
 * project's `.env` so the project's own tooling (and the agents working on it)
 * use their own database — never the control plane's `laravel` database.
 *
 * The create/drop statements run over the privileged `mysql_admin` connection
 * (see config/database.php), whose account has no access to `laravel` at all.
 * This is the structural guarantee that a stray `migrate:fresh` inside a
 * project can only ever wipe that project's own database.
 */
class ProjectDatabaseProvisioner
{
    /**
     * The managed block written into a project's CLAUDE.md, kept between these
     * markers so re-provisioning can replace it without touching other content.
     */
    private const CLAUDE_BEGIN = '<!-- developer-tool:db:begin -->';

    private const CLAUDE_END = '<!-- developer-tool:db:end -->';

    /**
     * Create (idempotently) the project's dedicated database + user and wire the
     * credentials into the project directory. Returns the credentials used.
     *
     * @return array{database: string, username: string, password: string, host: string, port: string}
     */
    public function provision(Project $project): array
    {
        $database = $this->databaseName($project);
        $username = $this->userName($project);
        $password = bin2hex(random_bytes(20));

        $this->guardIdentifier($database);
        $this->guardIdentifier($username);

        $admin = DB::connection('mysql_admin');

        $admin->statement("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        // CREATE then ALTER so a re-provision resets the password to the fresh one.
        $admin->statement("CREATE USER IF NOT EXISTS '{$username}'@'%' IDENTIFIED BY '{$password}'");
        $admin->statement("ALTER USER '{$username}'@'%' IDENTIFIED BY '{$password}'");
        $admin->statement("GRANT ALL PRIVILEGES ON `{$database}`.* TO '{$username}'@'%'");

        $credentials = [
            'database' => $database,
            'username' => $username,
            'password' => $password,
            'host' => (string) config('database.connections.mysql.host'),
            'port' => (string) config('database.connections.mysql.port'),
        ];

        $this->writeProjectEnv($project, $credentials);
        $this->writeClaudeNote($project, $credentials);

        return $credentials;
    }

    /**
     * Drop the project's database and user. Called when a project is deleted.
     */
    public function deprovision(Project $project): void
    {
        $database = $this->databaseName($project);
        $username = $this->userName($project);

        $this->guardIdentifier($database);
        $this->guardIdentifier($username);

        $admin = DB::connection('mysql_admin');

        $admin->statement("DROP DATABASE IF EXISTS `{$database}`");
        $admin->statement("DROP USER IF EXISTS '{$username}'@'%'");
    }

    /**
     * `proj_<slug>` — the project's database name. Slug is the project name
     * reduced to a safe identifier; never the shared `laravel` database.
     */
    public function databaseName(Project $project): string
    {
        return 'proj_'.$this->slug($project->name);
    }

    /**
     * The project's database user. MySQL caps usernames at 32 chars, so a long
     * project name is truncated and disambiguated with a short hash.
     */
    public function userName(Project $project): string
    {
        $name = $this->databaseName($project);

        if (strlen($name) <= 32) {
            return $name;
        }

        return 'proj_'.substr($this->slug($project->name), 0, 18).'_'.substr(md5($project->name), 0, 7);
    }

    private function slug(string $name): string
    {
        $slug = Str::of($name)->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();

        return $slug !== '' ? $slug : 'project';
    }

    /**
     * Identifiers are built from a strict [a-z0-9_] slug, but double-check before
     * they are ever interpolated into DDL.
     */
    private function guardIdentifier(string $identifier): void
    {
        if (! preg_match('/^[a-z0-9_]+$/', $identifier)) {
            throw new RuntimeException("Érvénytelen adatbázis-azonosító: {$identifier}");
        }
    }

    /**
     * Patch (or create) the project's `.env` so its DB_* keys point at the
     * project's own database. Existing keys are replaced in place; everything
     * else in the file is left untouched.
     *
     * @param  array{database: string, username: string, password: string, host: string, port: string}  $c
     */
    private function writeProjectEnv(Project $project, array $c): void
    {
        $path = rtrim($project->path, '/').'/.env';

        if (! is_dir($project->path)) {
            return;
        }

        $values = [
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $c['host'],
            'DB_PORT' => $c['port'],
            'DB_DATABASE' => $c['database'],
            'DB_USERNAME' => $c['username'],
            'DB_PASSWORD' => $c['password'],
        ];

        $contents = is_file($path) ? (string) file_get_contents($path) : '';

        foreach ($values as $key => $value) {
            $line = $key.'='.$value;
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            if (preg_match($pattern, $contents) === 1) {
                $contents = (string) preg_replace($pattern, $line, $contents);
            } else {
                $contents = rtrim($contents, "\n")."\n".$line."\n";
            }
        }

        file_put_contents($path, ltrim($contents, "\n"));
    }

    /**
     * Write a managed block into the project's CLAUDE.md telling agents to use
     * the project's own database and never to touch another one. Re-provisioning
     * replaces only the block between the markers.
     *
     * @param  array{database: string, username: string, password: string, host: string, port: string}  $c
     */
    private function writeClaudeNote(Project $project, array $c): void
    {
        if (! is_dir($project->path)) {
            return;
        }

        $path = rtrim($project->path, '/').'/CLAUDE.md';

        $block = self::CLAUDE_BEGIN."\n"
            ."## Adatbázis (kötelező)\n\n"
            ."Ennek a projektnek **saját, elkülönített** MySQL adatbázisa van. A `.env` már erre a DB-re van beállítva:\n\n"
            ."- `DB_HOST={$c['host']}`  `DB_DATABASE={$c['database']}`  `DB_USERNAME={$c['username']}`\n\n"
            .'**Soha ne** írd át a `DB_HOST` / `DB_DATABASE` értékeket, és **soha ne** futtass `migrate:fresh`, '
            .'`db:wipe` vagy bármilyen DROP műveletet a `laravel` nevű adatbázison vagy más projekt adatbázisán — '
            ."csak a fenti `{$c['database']}` adatbázison dolgozhatsz.\n"
            .self::CLAUDE_END;

        $contents = is_file($path) ? (string) file_get_contents($path) : '';

        $pattern = '/'.preg_quote(self::CLAUDE_BEGIN, '/').'.*?'.preg_quote(self::CLAUDE_END, '/').'/s';

        if (preg_match($pattern, $contents) === 1) {
            $contents = (string) preg_replace($pattern, $block, $contents);
        } else {
            $contents = $contents === '' ? $block."\n" : rtrim($contents, "\n")."\n\n".$block."\n";
        }

        file_put_contents($path, $contents);
    }
}
