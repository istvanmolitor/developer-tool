<?php

namespace App\Models;

use App\Enums\ProjectAppRunStatus;
use App\Enums\ProjectContainerStatus;
use App\Enums\ProjectProvisionStatus;
use App\Jobs\ProvisionProject;
use App\Services\ProjectDatabaseProvisioner;
use App\Services\Search\SearchService;
use Carbon\CarbonImmutable;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The enum- and date-cast attributes, typed for static analysis (the model uses
 * the `casts()` method, which larastan does not read, so these would otherwise
 * be seen as plain strings).
 *
 * @property ProjectProvisionStatus $provision_status
 * @property ProjectContainerStatus $container_status
 * @property Carbon|null $container_status_checked_at
 * @property int|null $app_port
 * @property ProjectAppRunStatus $app_run_status
 * @property Carbon|null $app_run_status_checked_at
 * @property bool $is_system
 */
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'path',
        'git_url',
        'legacy_git_url',
        'description',
        'stack_id',
        'stack_notes',
    ];

    /**
     * `provision_status` is intentionally NOT fillable: it is set only by the
     * controller and the {@see ProvisionProject} job, never through a
     * create/update form.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provision_status' => ProjectProvisionStatus::class,
            'container_status' => ProjectContainerStatus::class,
            'container_status_checked_at' => 'datetime',
            // app_port / app_run_status are platform-set (allocator + run jobs),
            // never through a create/update form, so they stay out of $fillable.
            'app_run_status' => ProjectAppRunStatus::class,
            'app_run_status_checked_at' => 'datetime',
            // The permanent system project's flag; set only by the seeder/service,
            // so it stays out of $fillable.
            'is_system' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Project $project): void {
            // The permanent system project is the fallback for every project-less
            // run; deleting it would break those. Guard every delete path (the
            // controller also blocks it earlier, with a friendlier message).
            if ($project->is_system) {
                throw new \RuntimeException('A rendszerprojekt nem törölhető.');
            }

            // The project's attachment files are removed here before its rows are
            // cascaded away, so no stored bytes are left orphaned on disk.
            $project->attachments()->each(fn (Attachment $attachment) => $attachment->delete());
        });

        // The database cascades the project's rows away without model events,
        // so their search documents are dropped in one go.
        static::deleted(function (Project $project): void {
            app(SearchService::class)->removeWhere('project_id', $project->id);

            // Drop the project's dedicated, isolated database + user. A failure
            // here must not leave the project record un-deleted.
            try {
                app(ProjectDatabaseProvisioner::class)->deprovision($project);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Computed, filesystem-derived attributes appended to array/JSON output.
     *
     * @var list<string>
     */
    protected $appends = [
        'exists',
        'is_git_repository',
        'last_modified_at',
    ];

    /**
     * The technology stack assigned to this project, if any. Its fields are
     * written into the project's CLAUDE.md so the developing agents follow it.
     *
     * @return BelongsTo<Stack, $this>
     */
    public function stack(): BelongsTo
    {
        return $this->belongsTo(Stack::class);
    }

    /**
     * The agent contexts (claude conversations) run against this project.
     *
     * @return HasMany<AgentContext, $this>
     */
    public function agentContexts(): HasMany
    {
        return $this->hasMany(AgentContext::class);
    }

    /**
     * The prompt runs executed against this project, through their contexts.
     *
     * @return HasManyThrough<PromptRun, AgentContext, $this>
     */
    public function promptRuns(): HasManyThrough
    {
        return $this->hasManyThrough(PromptRun::class, AgentContext::class);
    }

    /**
     * Document files imported from this project's docs folder.
     *
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * Tasks tracked for this project.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Sprints (time-boxed iterations) defined for this project.
     *
     * @return HasMany<Sprint, $this>
     */
    public function sprints(): HasMany
    {
        return $this->hasMany(Sprint::class);
    }

    /**
     * Files stored for this project (uploaded, synced from the attachments
     * folder, or saved from a message).
     *
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * Questionnaires an agent created for this project to collect answers, reached
     * through the agent contexts that run in the project.
     *
     * @return HasManyThrough<Questionnaire, AgentContext, $this>
     */
    public function questionnaires(): HasManyThrough
    {
        return $this->hasManyThrough(Questionnaire::class, AgentContext::class, 'project_id', 'agent_context_id', 'id', 'id');
    }

    /**
     * Use the project name in URLs so links stay human readable.
     */
    public function getRouteKeyName(): string
    {
        return 'name';
    }

    /**
     * URL-safe identifier derived from the name — the same slug the sandbox and
     * public-proxy subdomain use (`sandbox-<slug>`, `<slug>.<base-domain>`).
     */
    public function slug(): string
    {
        return Str::slug($this->name);
    }

    /**
     * Where a human opens the running app. With a public base domain configured
     * (test/prod behind Caddy) this is the per-project subdomain served by the
     * reverse proxy; otherwise it's the host-published port, which only works on
     * the machine running docker (local dev). Null when no app port is allocated.
     */
    public function appUrl(): ?string
    {
        if ($this->app_port === null) {
            return null;
        }

        $base = config('developer-tool.run.public_base_domain');

        if (is_string($base) && $base !== '') {
            $scheme = (string) config('developer-tool.run.public_scheme', 'https');

            return $scheme.'://'.$this->slug().'.'.$base.'/';
        }

        return 'http://localhost:'.$this->app_port;
    }

    /**
     * Whether the configured path currently exists on disk.
     *
     * @return Attribute<bool, never>
     */
    protected function exists(): Attribute
    {
        return Attribute::get(fn (): bool => is_dir($this->path));
    }

    /**
     * Whether the project directory is a git repository.
     *
     * @return Attribute<bool, never>
     */
    protected function isGitRepository(): Attribute
    {
        return Attribute::get(fn (): bool => is_dir($this->path.'/.git'));
    }

    /**
     * Last modification time of the project directory, if it exists.
     *
     * @return Attribute<?string, never>
     */
    protected function lastModifiedAt(): Attribute
    {
        return Attribute::get(function (): ?string {
            $modified = @filemtime($this->path);

            return $modified !== false
                ? CarbonImmutable::createFromTimestamp($modified)->toIso8601String()
                : null;
        });
    }
}
