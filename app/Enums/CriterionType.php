<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CriterionType: string
{
    use HasOptions;

    case Eliminatoire = 'eliminatoire';
    case Note = 'note';

    public function label(): string
    {
        return match ($this) {
            self::Eliminatoire => 'Éliminatoire (oui/non)',
            self::Note => 'Noté',
        };
    }
}
