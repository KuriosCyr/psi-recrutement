<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ContractType: string
{
    use HasOptions;

    case Cdi = 'cdi';
    case Cdd = 'cdd';
    case Consultance = 'consultance';
    case Stage = 'stage';

    public function label(): string
    {
        return match ($this) {
            self::Cdi => 'CDI',
            self::Cdd => 'CDD',
            self::Consultance => 'Consultance',
            self::Stage => 'Stage',
        };
    }
}
