<?php

namespace Database\Factories;

use App\Enums\ContractType;
use App\Enums\RequestStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class RecruitmentRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->manager(),
            'title' => 'Chargé(e) de suivi-évaluation',
            'justification' => 'Renforcement de l\'équipe pour le nouveau projet de santé communautaire.',
            'budget_line' => 'PRJ-SANTE-2026 / 6110',
            'contract_type' => ContractType::Cdd,
            'positions_count' => 1,
            'desired_start_date' => now()->addMonths(2)->format('Y-m-d'),
            'location' => 'Cotonou',
            'status' => RequestStatus::Brouillon,
        ];
    }

    public function status(RequestStatus $status): static
    {
        return $this->state(fn () => ['status' => $status, 'submitted_at' => $status === RequestStatus::Brouillon ? null : now()]);
    }
}
