<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Étape d'un avis de recrutement. */
enum PostingStatus: string
{
    use HasOptions;

    case Brouillon = 'brouillon';
    case Publie = 'publie';
    case Cloture = 'cloture';
    case Preselection = 'preselection';
    case Epreuves = 'epreuves';
    case Deliberation = 'deliberation';
    case Termine = 'termine';
    case Annule = 'annule';

    public function label(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Publie => 'Publié',
            self::Cloture => 'Clôturé (réception terminée)',
            self::Preselection => 'Présélection',
            self::Epreuves => 'Épreuves',
            self::Deliberation => 'Délibération',
            self::Termine => 'Terminé',
            self::Annule => 'Annulé',
        };
    }

    /** @return array<int, self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Brouillon => [self::Publie, self::Annule],
            self::Publie => [self::Cloture, self::Annule],
            self::Cloture => [self::Preselection, self::Publie, self::Annule],
            self::Preselection => [self::Epreuves, self::Deliberation, self::Annule],
            self::Epreuves => [self::Deliberation, self::Annule],
            self::Deliberation => [self::Epreuves, self::Termine, self::Annule],
            self::Termine, self::Annule => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Termine, self::Annule], true);
    }

    /** Étapes « en cours » pour le pilotage. */
    public static function active(): array
    {
        return [self::Publie, self::Cloture, self::Preselection, self::Epreuves, self::Deliberation];
    }
}
