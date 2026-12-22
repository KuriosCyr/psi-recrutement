<?php

namespace Database\Factories;

use App\Enums\ContractType;
use App\Enums\PostingStatus;
use App\Enums\PostingType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class JobPostingFactory extends Factory
{
    public function definition(): array
    {
        $title = 'Chargé(e) de programme '.Str::upper(Str::random(4));

        return [
            'reference' => 'PSI-'.now()->year.'-'.Str::upper(Str::random(6)),
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(5)),
            'title' => $title,
            'type' => PostingType::Offre,
            'contract_type' => ContractType::Cdd,
            'location' => 'Cotonou',
            'positions_count' => 1,
            'summary' => 'Appui à la mise en œuvre des activités de santé communautaire.',
            'description' => "Sous la supervision du coordonnateur, le ou la titulaire appuie la mise en œuvre des activités.\n\n- Planifier les activités\n- Suivre les indicateurs\n- Rédiger les rapports",
            'profile' => "- Bac+4 en santé publique ou sciences sociales\n- 3 ans d\'expérience en ONG",
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addDays(20),
            'status' => PostingStatus::Publie,
            'published_at' => now()->subDay(),
        ];
    }

    public function status(PostingStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => PostingStatus::Brouillon, 'published_at' => null]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['opens_at' => now()->subDays(30), 'closes_at' => now()->subDay()]);
    }
}
