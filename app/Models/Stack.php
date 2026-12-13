<?php

namespace App\Models;

use App\Services\ProjectStackWriter;
use Database\Factories\StackFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A reusable technology-stack preset (e.g. "Laravel + Vue", "Django + React").
 *
 * Defined once in the admin UI and assigned to any number of projects. The
 * preset's fields are written into each assigned project's CLAUDE.md by
 * {@see ProjectStackWriter}, so the agents developing that project
 * follow the project's stack rather than a stack baked into the agent prompts.
 */
class Stack extends Model
{
    /** @use HasFactory<StackFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'backend',
        'frontend',
        'database',
        'testing',
        'infra',
        'guidelines',
    ];

    /**
     * Projects this stack is assigned to.
     *
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}
