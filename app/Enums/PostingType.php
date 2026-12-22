<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PostingType: string
{
    use HasOptions;

    case Offre = 'offre';
    case Consultance = 'consultance';
    case Stage = 'stage';

    public function label(): string
    {
        return match ($this) {
            self::Offre => 'Offre d\'emploi',
            self::Consultance => 'Appel à consultants',
            self::Stage => 'Stage',
        };
    }
}
