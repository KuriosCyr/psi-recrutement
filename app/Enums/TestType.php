<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TestType: string
{
    use HasOptions;

    case Ecrit = 'ecrit';
    case Pratique = 'pratique';
    case Entretien = 'entretien';
    case Qcm = 'qcm';

    public function label(): string
    {
        return match ($this) {
            self::Ecrit => 'Test écrit',
            self::Pratique => 'Test pratique',
            self::Entretien => 'Entretien',
            self::Qcm => 'QCM en ligne',
        };
    }
}
