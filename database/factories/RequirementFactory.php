<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\Requirement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Requirement> */
class RequirementFactory extends Factory
{
    protected $model = Requirement::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'workspace_id' => fn (array $attributes) => Project::query()->whereKey($attributes['project_id'])->firstOrFail()->workspace_id,
            'code' => 'FR-'.fake()->unique()->numerify('###'), 'type' => 'functional',
            'current_revision' => 1, 'lock_version' => 1,
        ];
    }
}
