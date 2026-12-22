<?php

namespace Database\Factories;

use App\Enums\CriterionType;
use App\Models\JobPosting;
use Illuminate\Database\Eloquent\Factories\Factory;

class ScreeningCriterionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'job_posting_id' => JobPosting::factory(),
            'label' => 'Expérience pertinente',
            'guidance' => 'Apprécier le nombre d\'années et la proximité avec le poste.',
            'type' => CriterionType::Note,
            'max_score' => 10,
            'weight' => 1,
            'position' => 0,
        ];
    }

    public function eliminatory(): static
    {
        return $this->state(fn () => ['type' => CriterionType::Eliminatoire, 'label' => 'Diplôme requis', 'max_score' => null]);
    }
}
