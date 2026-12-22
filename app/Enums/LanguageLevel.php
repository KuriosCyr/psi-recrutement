<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum LanguageLevel: string
{
    use HasOptions;

    case Debutant = 'debutant';
    case Intermediaire = 'intermediaire';
    case Courant = 'courant';
    case Natif = 'natif';

    public function label(): string
    {
        return match ($this) {
            self::Debutant => 'Débutant',
            self::Intermediaire => 'Intermédiaire',
            self::Courant => 'Courant',
            self::Natif => 'Langue maternelle',
        };
    }
}
