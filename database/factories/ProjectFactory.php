<?php

namespace Database\Factories;

use App\Enums\ProjectProvisionStatus;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->unique()->slug(2);

        return [
            'name' => $name,
            // Derive the path from the configured projects directory so a test
            // that points it at a writable temp folder gets attachments and
            // docs under the project, not under the real `/projects`.
            'path' => rtrim((string) config('developer-tool.projects_path', '/projects'), '/').'/'.$name,
            'description' => $this->faker->optional()->sentence(),
            'provision_status' => ProjectProvisionStatus::Ready,
        ];
    }
}
