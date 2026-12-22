<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Gender: string
{
    use HasOptions;

    case Femme = 'F';
    case Homme = 'M';
    case NonPrecise = 'X';

    public function label(): string
    {
        return match ($this) {
            self::Femme => 'Femme',
            self::Homme => 'Homme',
            self::NonPrecise => 'Non précisé',
        };
    }
}
