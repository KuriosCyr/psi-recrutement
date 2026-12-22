<?php

namespace Database\Factories;

use Database\Seeders\Support\Benin;
use Illuminate\Database\Eloquent\Factories\Factory;

class DepartmentFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => Benin::pick(Benin::DEPARTEMENTS).' '.fake()->unique()->numberBetween(1, 99999)];
    }
}
