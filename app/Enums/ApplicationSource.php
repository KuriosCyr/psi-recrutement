<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ApplicationSource: string
{
    use HasOptions;

    case EnLigne = 'en_ligne';
    case Email = 'email';
    case Papier = 'papier';

    public function label(): string
    {
        return match ($this) {
            self::EnLigne => 'En ligne',
            self::Email => 'E-mail',
            self::Papier => 'Papier',
        };
    }
}
