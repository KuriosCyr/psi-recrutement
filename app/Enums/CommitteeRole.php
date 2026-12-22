<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CommitteeRole: string
{
    use HasOptions;

    case President = 'president';
    case Membre = 'membre';
    case Observateur = 'observateur';

    public function label(): string
    {
        return match ($this) {
            self::President => 'Président',
            self::Membre => 'Membre',
            self::Observateur => 'Observateur',
        };
    }
}
