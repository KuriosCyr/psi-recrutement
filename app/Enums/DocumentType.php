<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum DocumentType: string
{
    use HasOptions;

    case Cv = 'cv';
    case Lettre = 'lettre';
    case Diplome = 'diplome';
    case Identite = 'identite';
    case Autre = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Cv => 'CV',
            self::Lettre => 'Lettre de motivation',
            self::Diplome => 'Diplôme ou attestation',
            self::Identite => 'Pièce d\'identité',
            self::Autre => 'Autre pièce',
        };
    }
}
