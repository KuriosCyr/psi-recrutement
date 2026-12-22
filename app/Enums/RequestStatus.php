<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum RequestStatus: string
{
    use HasOptions;

    case Brouillon = 'brouillon';
    case Soumise = 'soumise';
    case Validee = 'validee';
    case Rejetee = 'rejetee';

    public function label(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Soumise => 'Soumise',
            self::Validee => 'Validée',
            self::Rejetee => 'Rejetée',
        };
    }
}
