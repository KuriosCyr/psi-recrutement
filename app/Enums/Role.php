<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Role: string
{
    use HasOptions;

    case Admin = 'admin';
    case Drh = 'drh';
    case Rh = 'rh';
    case Manager = 'manager';
    case Comite = 'comite';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Drh => 'DRH',
            self::Rh => 'RH',
            self::Manager => 'Manager',
            self::Comite => 'Membre de comité',
        };
    }

    /** RH et DRH pilotent tout le processus de recrutement. */
    public function isHr(): bool
    {
        return in_array($this, [self::Rh, self::Drh], true);
    }
}
