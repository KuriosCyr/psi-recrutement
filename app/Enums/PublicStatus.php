<?php

namespace App\Enums;

/** Seul statut visible par le candidat. */
enum PublicStatus: string
{
    case Recue = 'recue';
    case EnCours = 'en_cours';
    case Convoque = 'convoque';
    case Clos = 'clos';

    public function label(): string
    {
        return match ($this) {
            self::Recue => 'Reçue',
            self::EnCours => 'En cours d\'examen',
            self::Convoque => 'Convoqué',
            self::Clos => 'Clos',
        };
    }
}
