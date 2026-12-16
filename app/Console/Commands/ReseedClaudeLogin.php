<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Obsolete: sandboxes no longer keep a per-project copy of the claude login.
 * Every sidecar mounts the one shared `claude-config` volume live, so a
 * re-login into the shared account reaches all projects immediately — there is
 * nothing to re-seed. Kept as a no-op so old runbooks/muscle-memory still work.
 */
class ReseedClaudeLogin extends Command
{
    protected $signature = 'projects:reseed-claude-login {--project= : (már nincs hatása)}';

    protected $description = 'Elavult: a sandboxok a közös claude logint élőben mountolják, nincs mit újraseedelni.';

    public function handle(): int
    {
        $this->info('Nincs teendő: a projektek a közös claude bejelentkezést (claude-config volume) élőben használják.');
        $this->line('Újbóli bejelentkezés után a futó sandboxok automatikusan a friss tokent látják — nem kell újraseedelni.');

        return self::SUCCESS;
    }
}
