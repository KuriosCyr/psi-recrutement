<?php

namespace Database\Factories;

use App\Enums\TestType;
use App\Models\JobPosting;
use Illuminate\Database\Eloquent\Factories\Factory;

class TestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'job_posting_id' => JobPosting::factory(),
            'type' => TestType::Ecrit,
            'title' => 'Test écrit',
            'scheduled_at' => now()->addDays(5)->setTime(9, 0),
            'location' => 'Siège PSI Bénin, Cotonou',
            'max_score' => 20,
            'weight' => 1,
            'position' => 0,
        ];
    }

    public function type(TestType $type): static
    {
        return $this->state(fn () => ['type' => $type, 'title' => $type->label()]);
    }
}
