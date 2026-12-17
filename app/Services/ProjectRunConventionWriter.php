<?php

namespace App\Services;

use App\Models\Project;

/**
 * Writes the project's RUN CONVENTION into its CLAUDE.md as a managed block, so
 * every agent (and the human reading the repo) knows the single contract that
 * makes the project "clone/generate → one command → it runs". The platform owns
 * the port and this convention; the DevOps agent authors the actual Docker files
 * to satisfy it.
 *
 * The block lives between fixed markers — exactly like {@see ProjectStackWriter}
 * and {@see ProjectDatabaseProvisioner} — so re-writing it only ever replaces the
 * block. It is a no-op when the run feature is off, the directory is not on disk
 * yet, or the project has no allocated port.
 */
class ProjectRunConventionWriter
{
    private const BEGIN = '<!-- developer-tool:run:begin -->';

    private const END = '<!-- developer-tool:run:end -->';

    /**
     * Sync the project's run-convention block in its CLAUDE.md.
     */
    public function write(Project $project): void
    {
        if (! is_dir($project->path)) {
            return;
        }

        $path = rtrim($project->path, '/').'/CLAUDE.md';
        $contents = is_file($path) ? (string) file_get_contents($path) : '';
        $pattern = '/\n*'.preg_quote(self::BEGIN, '/').'.*?'.preg_quote(self::END, '/').'/s';

        $block = $this->block($project);

        // Feature off, or no port yet → drop any existing block entirely.
        if ($block === null) {
            if (preg_match($pattern, $contents) === 1) {
                $contents = (string) preg_replace($pattern, '', $contents);
                file_put_contents($path, ltrim($contents, "\n"));
            }

            return;
        }

        if (preg_match('/'.preg_quote(self::BEGIN, '/').'.*?'.preg_quote(self::END, '/').'/s', $contents) === 1) {
            $contents = (string) preg_replace(
                '/'.preg_quote(self::BEGIN, '/').'.*?'.preg_quote(self::END, '/').'/s',
                $block,
                $contents,
            );
        } else {
            $contents = $contents === '' ? $block."\n" : rtrim($contents, "\n")."\n\n".$block."\n";
        }

        file_put_contents($path, ltrim($contents, "\n"));
    }

    /**
     * Build the managed block, or null when there is nothing to write (feature
     * off or no allocated port).
     */
    private function block(Project $project): ?string
    {
        if (! config('developer-tool.run.enabled')) {
            return null;
        }

        if ($project->app_port === null) {
            return null;
        }

        $port = $project->app_port;
        $script = (string) config('developer-tool.run.script', 'run.sh');
        $network = (string) config('developer-tool.run.shared_network');

        $lines = [
            self::BEGIN,
            '## Futtatás — Docker (kötelező)',
            '',
            'Ennek a projektnek **Docker-alapon, egyetlen paranccsal futtathatónak** kell lennie. '
                .'Ezt a környezetet a **DevOps agent** készíti el a projekt valódi stackjéhez '
                .'(Dockerfile/compose), de a következő keretet KÖTELEZŐ betartani, hogy a platform '
                .'„Futtatás" gombja és a fejlesztő is egységesen tudja indítani:',
            '',
            '- A projekt gyökerében legyen egy **futtatható `./'.$script.'`**, amely ezeket az alparancsokat támogatja:',
            '  - `./'.$script.' up` — elindítja az appot a háttérben (detached).',
            '  - `./'.$script.' down` — leállítja.',
            '  - `./'.$script.' status` — ha fut, 0 kilépési kóddal `running`-ot ír ki, egyébként `stopped`-ot.',
            '  - Argumentum nélküli `./'.$script.'` = `up`, majd a logok követése.',
            '- Az appot a **`APP_PORT` host-porton** tedd elérhetővé (ez a projekt kiosztott portja: **'.$port.'**, '
                .'a `.env`-ben is `APP_PORT='.$port.'`). A megnyitható cím: `http://localhost:'.$port.'`.',
            '- A compose bármely **bind-mount forrása** a `${DT_PROJECT_PATH:-.}` változót használja, hogy '
                .'ugyanaz a `'.$script.'` működjön a hostról futtatva (`.`) és a platform által futtatva is '
                .'(a platform a host-nézetű útvonalat adja át a `DT_PROJECT_PATH`-ban).',
            '- Kizárólag **Dockerre** támaszkodj (ne feltételezz host-oldali PHP/Node/Flutter telepítést a futtatáshoz).',
            '',
            'Adatbázis: a projekt saját `proj_*` adatbázisának elérési adatai már a `.env`-ben vannak. '
                .'Használhatod a megosztott MySQL-t úgy, hogy a compose-ban a projektet a külső '
                .'`'.$network.'` hálózatra csatlakoztatod (ekkor a `mysql` hostnév feloldódik), '
                .'vagy indíthatsz saját DB-konténert — ez a te döntésed, de a `.env` `DB_HOST`/`DB_DATABASE` '
                .'értékeit ne írd át.',
            '',
            'Ha a `'.$script.'` még nem létezik, az a DevOps feladat tárgya: hozd létre a fentiek szerint.',
            self::END,
        ];

        return implode("\n", $lines);
    }
}
