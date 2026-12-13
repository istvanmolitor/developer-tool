<?php

namespace App\Services;

use App\Models\Project;

/**
 * Writes a project's assigned technology stack into its CLAUDE.md as a managed
 * block, so every `claude -p` run on the project (which runs with the project
 * directory as its working directory, and so auto-loads CLAUDE.md) follows that
 * stack. This is what makes the stack a property of the PROJECT rather than of
 * the agents: no agent prompt names a stack; the project's CLAUDE.md does.
 *
 * The block lives between fixed markers, exactly like
 * {@see ProjectDatabaseProvisioner}'s DB note, so writing it repeatedly only
 * ever replaces the block and leaves the rest of CLAUDE.md untouched. When the
 * project has neither a stack nor stack notes, the block is removed.
 */
class ProjectStackWriter
{
    private const BEGIN = '<!-- developer-tool:stack:begin -->';

    private const END = '<!-- developer-tool:stack:end -->';

    /**
     * Sync the project's stack block in its CLAUDE.md with the currently
     * assigned stack and project-specific notes. No-op if the directory is not
     * on disk yet (a git-clone project writes it after provisioning instead).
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

        // No stack and no notes → drop any existing block entirely.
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
     * Build the managed block from the project's stack + notes, or null when
     * there is nothing to write.
     */
    private function block(Project $project): ?string
    {
        $project->loadMissing('stack');
        $stack = $project->stack;
        $notes = trim((string) $project->stack_notes);

        if ($stack === null && $notes === '') {
            return null;
        }

        $lines = [self::BEGIN, '## Technológiai stack (kötelező)', ''];

        if ($stack !== null) {
            $lines[] = 'Ez a projekt a **'.$stack->name.'** technológiai stacket használja. '
                .'Kövesd ezt a stacket és a projekt meglévő konvencióit; ne válts más technológiára.';
            $lines[] = '';

            $rows = array_filter([
                'Backend' => $stack->backend,
                'Frontend' => $stack->frontend,
                'Adatbázis' => $stack->database,
                'Tesztelés' => $stack->testing,
                'Infrastruktúra' => $stack->infra,
            ], fn (?string $value): bool => $value !== null && trim($value) !== '');

            foreach ($rows as $label => $value) {
                $lines[] = '- **'.$label.':** '.trim((string) $value);
            }

            $guidelines = trim((string) $stack->guidelines);

            if ($guidelines !== '') {
                $lines[] = '';
                $lines[] = $guidelines;
            }
        }

        if ($notes !== '') {
            $lines[] = '';
            $lines[] = '### Projekt-specifikus megjegyzések';
            $lines[] = '';
            $lines[] = $notes;
        }

        $lines[] = self::END;

        return implode("\n", $lines);
    }
}
