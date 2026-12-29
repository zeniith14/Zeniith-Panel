<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Projects\Models\Project;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        return ['number' => 'PRJ-'.fake()->unique()->numerify('T####'), 'name' => 'Cablaggio sede', 'status' => 'active'];
    }
}
