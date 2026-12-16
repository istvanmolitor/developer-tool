<?php

namespace App\Services;

use App\Models\Project;

/**
 * Writes the "read-only legacy reference" rule into a modernization project's
 * CLAUDE.md as a managed block, exactly like {@see ProjectStackWriter} and
 * {@see ProjectDatabaseProvisioner} do for their notes. Every `claude -p` run on
 * the project auto-loads CLAUDE.md, so the agents learn that `legacy/` is a
 * read-only reference and the new system is rebuilt from scratch in the gyökér.
 *
 * The block lives between fixed markers, so writing it repeatedly only replaces
 * the block and leaves the rest of CLAUDE.md untouched. For a non-modernization
 * project (no legacy_git_url) any existing block is removed.
 */
class ProjectLegacyNoteWriter
{
    private const BEGIN = '<!-- developer-tool:legacy:begin -->';

    private const END = '<!-- developer-tool:legacy:end -->';

    /**
     * Sync the project's legacy-reference block in its CLAUDE.md. No-op if the
     * directory is not on disk yet.
     */
    public function write(Project $project): void
    {
        if (! is_dir($project->path)) {
            return;
        }

        $path = rtrim($project->path, '/').'/CLAUDE.md';
        $contents = is_file($path) ? (string) file_get_contents($path) : '';
        $pattern = '/'.preg_quote(self::BEGIN, '/').'.*?'.preg_quote(self::END, '/').'/s';

        $block = $project->legacy_git_url ? $this->block() : null;

        // Not a modernization project → drop any existing block entirely.
        if ($block === null) {
            if (preg_match($pattern, $contents) === 1) {
                $contents = (string) preg_replace('/\n*'.preg_quote(self::BEGIN, '/').'.*?'.preg_quote(self::END, '/').'/s', '', $contents);
                file_put_contents($path, ltrim($contents, "\n"));
            }

            return;
        }

        if (preg_match($pattern, $contents) === 1) {
            $contents = (string) preg_replace($pattern, $block, $contents);
        } else {
            $contents = $contents === '' ? $block."\n" : rtrim($contents, "\n")."\n\n".$block."\n";
        }

        file_put_contents($path, ltrim($contents, "\n"));
    }

    /**
     * The managed block: the read-only legacy rule for a modernization project.
     */
    private function block(): string
    {
        return implode("\n", [
            self::BEGIN,
            '## Legacy referencia (kötelező)',
            '',
            'Ez egy **modernizációs** projekt. A `legacy/` mappa a régi rendszer forrása, és '
                .'**KIZÁRÓLAG OLVASHATÓ REFERENCIA**: SOHA ne szerkeszd a `legacy/` tartalmát.',
            '',
            'A régi rendszert **ne portold 1:1-ben**. Az új rendszer a projekt **gyökerében**, a '
                .'fenti technológiai stackben készül **nulláról** — a `legacy/` csak azt mondja meg, '
                .'*mit* csináljon a rendszer (követelmény), nem azt, *hogyan* legyen megírva.',
            self::END,
        ]);
    }
}
