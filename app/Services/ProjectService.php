<?php

namespace App\Services;

use App\Enums\ProjectProvisionStatus;
use App\Jobs\ProvisionProject;
use App\Models\Project;
use App\Repositories\Contracts\ProjectRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\Rule;
use RuntimeException;

class ProjectService
{
    /**
     * Memoized system project, so the fallback does not re-query (or re-create)
     * on every resolution within a request.
     */
    private ?Project $systemProject = null;

    public function __construct(
        private ProjectRepository $projects,
        private ProjectStackWriter $stacks,
    ) {}

    /**
     * The permanent "system" project: the fallback every project-less run lands
     * on (a project-less run-agent prompt, a mailbox without a project, a context
     * whose project was deleted). Resolved once; created on first use if missing,
     * so it exists even before the seeder runs — its directory and a small
     * CLAUDE.md are written, and the row is flagged `is_system` (which blocks
     * deletion, see {@see Project::booted()}).
     *
     * Creation is idempotent and race-safe: the name is unique, so a losing
     * concurrent create simply re-reads the winner's row.
     */
    public function systemProject(): Project
    {
        if ($this->systemProject !== null) {
            return $this->systemProject;
        }

        $existing = $this->projects->firstSystem();

        if ($existing !== null) {
            return $this->systemProject = $existing;
        }

        return $this->systemProject = $this->createSystemProject();
    }

    /**
     * Create the system project row + directory. The directory is made (and a
     * CLAUDE.md written) before the row, and a unique-name collision from a
     * concurrent create falls back to re-reading the existing row.
     */
    private function createSystemProject(): Project
    {
        $name = $this->systemProjectName();
        $path = $this->pathFor($name);

        $this->createDirectory($path);
        $this->writeSystemReadme($path);

        try {
            $project = new Project;
            $project->forceFill([
                'name' => $name,
                'path' => $path,
                'is_system' => true,
                'provision_status' => ProjectProvisionStatus::Ready,
            ]);
            $this->projects->save($project);

            return $project;
        } catch (\Throwable $e) {
            // Lost a race (or the name is already taken): the existing row wins.
            $existing = $this->projects->firstSystem() ?? $this->projects->findByName($name);

            if ($existing !== null) {
                return $existing;
            }

            throw $e;
        }
    }

    /**
     * The configured system project name, guarded like any other project name so
     * a misconfiguration cannot escape the projects directory.
     */
    public function systemProjectName(): string
    {
        $name = trim((string) config('developer-tool.system_project', 'system'));

        if (! $this->isValidName($name)) {
            throw new RuntimeException("Érvénytelen system_project név a konfigurációban: {$name}");
        }

        return $name;
    }

    /**
     * Write the system project's CLAUDE.md the first time its directory is made,
     * so the orchestrator knows what this workspace is for. Never overwrites an
     * existing file (the agents may have added to it).
     */
    private function writeSystemReadme(string $path): void
    {
        $file = rtrim($path, '/').'/CLAUDE.md';

        if (is_file($file)) {
            return;
        }

        file_put_contents($file, <<<'MD'
        # Rendszerprojekt (system)

        Ez a developer-tool állandó rendszerprojektje. Nem törölhető, és ez a
        tartalék minden olyan futtatáshoz, amelyhez nincs saját projekt:

        - projekt nélkül indított `run-agent` prompt,
        - projekt nélküli postafiókba érkező levél,
        - olyan beszélgetés, amelynek a projektjét időközben törölték.

        ## Ebben a projektben NINCS fejlesztés

        A rendszerprojekt kizárólag koordinációra és a projekteken átívelő
        teendőkre szolgál — **itt nem születik termék**. Ha bármely agent
        feladatot kap a rendszerprojektben, **ne kezdjen el itt fejleszteni**:
        ne írj ide alkalmazáskódot, migrációt, komponenst, sablont, tesztet
        vagy dokumentációt, és ne futtass itt build/deploy lépést.

        Helyette:

        - **hozz létre egy új projektet** a munkának (`create-project` MCP
          eszköz), és oda vedd fel a feladatot, **vagy**
        - **add tovább a feladatot egy meglévő másik projekt** megfelelő
          agentjének.

        A rendszerprojekt könyvtárába tehát soha ne készíts terméket.

        Jellemzően innen koordinálja a projektvezető a projekteken átívelő
        teendőket — például amikor levélben azt kérik, hogy hozzon létre egy új
        projektet. Új projektet a `create-project` MCP eszközzel lehet létrehozni.

        MD);
    }

    /**
     * Absolute path to the directory that contains the project directories
     * this tool can import from.
     */
    public function projectsPath(): string
    {
        return rtrim((string) config('developer-tool.projects_path'), '/');
    }

    /**
     * Every registered project, newest activity first.
     *
     * @return Collection<int, Project>
     */
    public function all(): Collection
    {
        return $this->projects->allOrderedByName();
    }

    /**
     * Resolve a single registered project by its (unique) name.
     */
    public function find(string $name): ?Project
    {
        if (! $this->isValidName($name)) {
            return null;
        }

        return $this->projects->findByName($name);
    }

    /**
     * Absolute filesystem path for a directory name inside the projects dir.
     */
    public function pathFor(string $name): string
    {
        return $this->projectsPath().'/'.$name;
    }

    /**
     * Immediate subdirectories of the projects directory. Used to import
     * existing project directories into the database.
     *
     * @return Collection<int, string>
     */
    public function scanDirectories(): Collection
    {
        $base = $this->projectsPath();

        if (! is_dir($base)) {
            return collect();
        }

        return collect(scandir($base) ?: [])
            ->reject(fn (string $entry): bool => in_array($entry, ['.', '..'], true))
            ->filter(fn (string $entry): bool => is_dir($base.'/'.$entry))
            ->values();
    }

    /**
     * Directory names inside the projects directory that exist on disk but are
     * not yet registered as a project. Feeds the "existing folder" dropdown of
     * the create form.
     *
     * @return list<string>
     */
    public function availableDirectories(): array
    {
        $existing = $this->projects->names();

        return array_values(
            $this->scanDirectories()
                ->reject(fn (string $name): bool => in_array($name, $existing, true))
                ->all()
        );
    }

    /**
     * Whether a directory with the given (project) name already exists on disk
     * under the projects directory.
     */
    public function directoryExists(string $name): bool
    {
        return $this->isValidName($name) && is_dir($this->pathFor($name));
    }

    /**
     * Derive a folder name from a git repository URL, e.g.
     * `https://github.com/user/repo.git` or `git@github.com:user/repo.git`
     * both become `repo`.
     */
    public function deriveNameFromGitUrl(string $url): string
    {
        $trimmed = rtrim(trim($url), '/');
        $trimmed = (string) preg_replace('/\.git$/i', '', $trimmed);
        $segment = (string) preg_replace('#^.*[/:]#', '', $trimmed);

        return $segment;
    }

    /**
     * Resolve the project name and absolute path from the raw creation input
     * (the web form and the `create-project` MCP tool share this).
     *
     * `existing` takes the name from the directory, `git` from the explicit
     * name or else the repository URL, `new` and `modernize` only from the
     * explicit name (a modernize project is named explicitly, never derived
     * from the legacy repository URL).
     *
     * @param  array<string, mixed>  $input
     * @return array{name: string, path: string}
     */
    public function resolveNameAndPath(array $input): array
    {
        $explicitName = $this->stringInput($input, 'name');
        $explicitName = $explicitName !== '' ? $explicitName : null;

        $name = match ($input['mode'] ?? null) {
            'existing' => $this->stringInput($input, 'directory'),
            'git' => $explicitName ?? $this->deriveNameFromGitUrl($this->stringInput($input, 'git_url')),
            default => $explicitName ?? '',
        };

        $name = trim($name);

        return [
            'name' => $name,
            'path' => $name !== '' ? $this->pathFor($name) : '',
        ];
    }

    /**
     * Validation rules for creating a project, applied to the input merged with
     * {@see resolveNameAndPath()}.
     *
     * `$mode` is the raw, not yet validated input (it may be any type); it is
     * only ever compared strictly, the `mode` rule reports invalid values.
     *
     * @return array<string, mixed>
     */
    public function creationRules(mixed $mode): array
    {
        return [
            'mode' => ['required', Rule::in(['existing', 'new', 'git', 'modernize'])],
            'name' => [
                'required',
                'string',
                'max:255',
                'regex:/^[^\/\\\\]+$/',
                // `.`/`..` and control characters would escape or corrupt the
                // projects directory path.
                fn ($attribute, $value, $fail) => is_string($value) && ! $this->isValidName($value)
                    && $fail('Érvénytelen mappanév.'),
                Rule::unique('projects', 'name'),
                // A folder that is created (mkdir) or cloned into must not
                // already exist on disk.
                Rule::when(
                    in_array($mode, ['new', 'git', 'modernize'], true),
                    [fn ($attribute, $value, $fail) => is_string($value) && $this->directoryExists($value)
                        && $fail('Ez a mappa már létezik a projektek könyvtárában.')],
                ),
            ],
            // Only the "existing" mode picks a directory; the form still sends
            // an empty value in the other modes, which must not be validated.
            'directory' => Rule::when(
                $mode === 'existing',
                ['required', Rule::in($this->availableDirectories())],
                ['nullable'],
            ),
            // The git link is always optional: an empty git-mode project simply
            // gets an empty folder (mkdir) instead of a clone.
            'git_url' => [
                'nullable',
                'string',
                'max:1024',
                fn ($attribute, $value, $fail) => is_string($value) && ! $this->isAllowedGitUrl(trim($value))
                    && $fail('Csak https://, ssh:// vagy user@host:útvonal formátumú git link adható meg.'),
            ],
            // The legacy repository a modernization project is rewritten from: it
            // is cloned into the new project's read-only `legacy/` folder. Only
            // `modernize` mode uses (and requires) it; validated like `git_url`.
            'legacy_git_url' => [
                $mode === 'modernize' ? 'required' : 'nullable',
                'string',
                'max:1024',
                fn ($attribute, $value, $fail) => is_string($value) && trim($value) !== ''
                    && ! $this->isAllowedGitUrl(trim($value))
                    && $fail('Csak https://, ssh:// vagy user@host:útvonal formátumú git link adható meg.'),
            ],
            'path' => ['required', 'string', 'max:1024'],
            'description' => ['nullable', 'string', 'max:2000'],
            // A modernization project is rebuilt from scratch in a target stack,
            // so the stack is mandatory there; optional in every other mode.
            'stack_id' => [$mode === 'modernize' ? 'required' : 'nullable', 'integer', 'exists:stacks,id'],
            'stack_notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function creationMessages(): array
    {
        return [
            'name.regex' => 'A név nem tartalmazhat perjelet.',
            'name.required' => 'Adj meg egy mappanevet (git link esetén a név a repóból is származhat).',
            'directory.required' => 'Válassz egy meglévő mappát.',
            'directory.in' => 'A kiválasztott mappa nem érhető el.',
            'legacy_git_url.required' => 'Add meg a modernizálandó (legacy) rendszer git linkjét.',
            'stack_id.required' => 'Válassz cél-stacket a modernizációhoz.',
        ];
    }

    /**
     * Persist a validated project and make its directory available.
     *
     * Only a `git clone` can be slow (or fail), so that alone is deferred to
     * the background {@see ProvisionProject} job (status `pending`). An empty
     * folder (`new` mode, or `git` mode without a URL) is created with a plain
     * `mkdir` right here, so the directory exists the moment the request
     * returns instead of a queue worker round-trip later. `existing` points at
     * a directory already on disk, so it is ready with no filesystem work.
     *
     * @param  array<string, mixed>  $validated
     */
    public function createProject(array $validated): Project
    {
        $mode = $validated['mode'];
        $gitUrl = $mode === 'git' ? $this->nullableTrimmed($validated['git_url'] ?? null) : null;
        // A modernization project clones the legacy source into its `legacy/`
        // folder; the project root itself starts empty and is rewritten later.
        $legacyGitUrl = $mode === 'modernize' ? $this->nullableTrimmed($validated['legacy_git_url'] ?? null) : null;

        // Any clone (the project itself, or a modernization's legacy reference)
        // is the only slow/failure-prone step; everything else is an instant
        // mkdir (or nothing, for `existing`).
        $needsProvisioning = $gitUrl !== null || $legacyGitUrl !== null;

        $project = new Project;
        $project->forceFill([
            'name' => $validated['name'],
            'path' => $validated['path'],
            'git_url' => $gitUrl,
            'legacy_git_url' => $legacyGitUrl,
            'description' => $this->nullableTrimmed($validated['description'] ?? null),
            'stack_id' => $validated['stack_id'] ?? null,
            'stack_notes' => $this->nullableTrimmed($validated['stack_notes'] ?? null),
            'provision_status' => $needsProvisioning
                ? ProjectProvisionStatus::Pending
                : ProjectProvisionStatus::Ready,
        ]);
        $this->projects->save($project);

        if ($needsProvisioning) {
            // The directory does not exist yet; the stack note (and, for a
            // modernization project, the legacy clone and its analysis task) are
            // handled once provisioning finishes, in the ProvisionProject job.
            ProvisionProject::dispatch($project);
        } else {
            if ($mode !== 'existing') {
                $this->provisionDirectory($project);
            }

            $this->stacks->write($project);

            // A freshly generated (`new`) project is made runnable with Docker
            // right away: port allocated, run convention written, DevOps task
            // opened. An `existing` project is left untouched — it is only being
            // registered, not generated. A failure here must not 500 the request
            // that created the project; it can be backfilled with
            // `projects:provision-run`.
            if ($mode === 'new') {
                try {
                    app(ProjectRunEnvironmentProvisioner::class)->provision($project);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $project;
    }

    /**
     * Create the empty project directory synchronously, recording a failure on
     * the project (instead of throwing) so a filesystem error cannot 500 the
     * request that created the project row.
     */
    private function provisionDirectory(Project $project): void
    {
        try {
            $this->createDirectory($project->path);
        } catch (\Throwable $e) {
            $project->forceFill([
                'provision_status' => ProjectProvisionStatus::Failed,
                'provision_error' => $e->getMessage(),
            ]);
            $this->projects->save($project);
        }
    }

    /**
     * Create an empty project directory. No-op if it already exists.
     */
    public function createDirectory(string $path): void
    {
        $this->ensureProjectPath($path);

        if (is_dir($path)) {
            return;
        }

        if (! @mkdir($path, 0755, true) && ! is_dir($path)) {
            throw new RuntimeException("Nem sikerült létrehozni a könyvtárat: {$path}");
        }
    }

    /**
     * Clone a git repository into the given target path.
     *
     * The URL is re-checked here (not only at validation) and passed after
     * `--`, so it can never be parsed as a git option; git itself is limited
     * to the https/ssh transports (no file://, ext::, local paths).
     */
    public function cloneRepository(string $url, string $path): void
    {
        if (! $this->isAllowedGitUrl($url)) {
            throw new RuntimeException('Nem engedélyezett git link.');
        }

        $this->ensureProjectPath($path);

        $result = Process::timeout($this->cloneTimeout())
            ->env(['GIT_ALLOW_PROTOCOL' => 'https:ssh'])
            ->run(['git', 'clone', '--', $url, $path]);

        if ($result->failed()) {
            throw new RuntimeException(
                trim($result->errorOutput()) ?: 'A git clone sikertelen volt.'
            );
        }
    }

    /**
     * Prepare a modernization project on disk: create the (empty) project root,
     * clone the legacy source into its read-only `legacy/` subfolder, strip the
     * clone's own `.git` (so no foreign repository nests inside the project), and
     * add `legacy/` to the project's `.gitignore` so the reference never lands in
     * the new system's own version control.
     */
    public function provisionLegacy(Project $project, string $subdir = 'legacy'): void
    {
        // Validates that the path stays inside the projects directory and creates
        // the empty root the new (rewritten) system will be built in.
        $this->createDirectory($project->path);

        $target = rtrim($project->path, '/').'/'.$subdir;

        $this->cloneRepositoryInto((string) $project->legacy_git_url, $target);

        // The legacy clone is a read-only reference, not a nested repository.
        File::deleteDirectory($target.'/.git');

        $this->ensureGitignoreEntry($project->path, $subdir.'/');
    }

    /**
     * Clone a git repository into an arbitrary target directory (used for the
     * `legacy/` reference, whose parent is the project dir rather than the
     * projects root, so {@see cloneRepository()}'s path guard would reject it).
     *
     * A shallow (`--depth 1`) clone keeps large legacy histories out; the URL is
     * re-checked and passed after `--`, and git is limited to https/ssh, exactly
     * like {@see cloneRepository()}.
     */
    public function cloneRepositoryInto(string $url, string $target): void
    {
        if (! $this->isAllowedGitUrl($url)) {
            throw new RuntimeException('Nem engedélyezett git link.');
        }

        $result = Process::timeout($this->cloneTimeout())
            ->env(['GIT_ALLOW_PROTOCOL' => 'https:ssh'])
            ->run(['git', 'clone', '--depth', '1', '--', $url, $target]);

        if ($result->failed()) {
            throw new RuntimeException(
                trim($result->errorOutput()) ?: 'A git clone sikertelen volt.'
            );
        }
    }

    /**
     * Ensure the project's `.gitignore` contains the given entry (appending it on
     * its own line when missing), creating the file if needed.
     */
    public function ensureGitignoreEntry(string $projectPath, string $entry): void
    {
        $path = rtrim($projectPath, '/').'/.gitignore';
        $contents = is_file($path) ? (string) file_get_contents($path) : '';

        $lines = preg_split('/\R/', $contents) ?: [];

        if (in_array($entry, array_map('trim', $lines), true)) {
            return;
        }

        $contents = $contents === '' ? $entry."\n" : rtrim($contents, "\n")."\n".$entry."\n";

        file_put_contents($path, $contents);
    }

    /**
     * Max seconds a `git clone` may run before timing out.
     */
    private function cloneTimeout(): int
    {
        return (int) config('developer-tool.clone_timeout', 900);
    }

    /**
     * Import any project directory that is not yet registered. Returns the
     * names that were created.
     *
     * @return list<string>
     */
    public function importFromDisk(): array
    {
        $existing = $this->projects->names();

        return array_values(
            $this->scanDirectories()
                ->reject(fn (string $name): bool => in_array($name, $existing, true))
                ->map(function (string $name): string {
                    $this->projects->create([
                        'name' => $name,
                        'path' => $this->pathFor($name),
                    ]);

                    return $name;
                })
                ->all()
        );
    }

    /**
     * Whether the given git URL uses an allowed transport: `https://`,
     * `ssh://` or the scp-like `user@host:path`. Option-like values (`-…`),
     * `file://`, `ext::` and local paths are rejected.
     */
    public function isAllowedGitUrl(string $url): bool
    {
        $host = '[A-Za-z0-9][A-Za-z0-9.-]*';
        $visible = '[^\s\x00-\x1F\x7F]';

        $isUrl = preg_match(
            '#^(https|ssh)://([^@/\s\x00-\x1F\x7F]+@)?'.$host.'(:\d+)?/'.$visible.'+$#D',
            $url,
        ) === 1;

        $isScpLike = preg_match(
            '#^[A-Za-z0-9_][A-Za-z0-9._-]*@'.$host.':[^\s\x00-\x1F\x7F-]'.$visible.'*$#D',
            $url,
        ) === 1;

        return $isUrl || $isScpLike;
    }

    /**
     * Guard against provisioning outside the projects directory: the path's
     * parent must be exactly {@see projectsPath()} and its last segment a
     * valid folder name.
     */
    private function ensureProjectPath(string $path): void
    {
        if (dirname($path) !== $this->projectsPath() || ! $this->isValidName(basename($path))) {
            throw new RuntimeException("A projekt útvonala a projektek könyvtárán kívülre mutat: {$path}");
        }
    }

    /**
     * Trimmed string input value, or `''` when missing or not a string.
     *
     * @param  array<string, mixed>  $input
     */
    private function stringInput(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    }

    /**
     * Trim a string and turn an empty one into null (the MCP path has no
     * TrimStrings/ConvertEmptyStringsToNull middleware).
     */
    private function nullableTrimmed(mixed $value): ?string
    {
        $trimmed = is_string($value) ? trim($value) : '';

        return $trimmed !== '' ? $trimmed : null;
    }

    private function isValidName(string $name): bool
    {
        return $name !== ''
            && ! str_contains($name, '/')
            && ! str_contains($name, '\\')
            && $name !== '.'
            && $name !== '..'
            && preg_match('/[\x00-\x1F\x7F]/', $name) !== 1;
    }
}
