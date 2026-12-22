<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum QuestionType: string
{
    use HasOptions;

    case Texte = 'texte';
    case Choix = 'choix';
    case OuiNon = 'oui_non';
    case Fichier = 'fichier';

    public function label(): string
    {
        return match ($this) {
            self::Texte => 'Texte libre',
            self::Choix => 'Choix dans une liste',
            self::OuiNon => 'Oui / Non',
            self::Fichier => 'Fichier à joindre',
        };
    }
}
