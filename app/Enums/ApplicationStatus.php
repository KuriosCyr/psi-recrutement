<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Statut interne d'un dossier. Jamais montré tel quel au candidat. */
enum ApplicationStatus: string
{
    use HasOptions;

    case Recue = 'recue';
    case EnExamen = 'en_examen';
    case Ecarte = 'ecarte';
    case Preselectionne = 'preselectionne';
    case Convoque = 'convoque';
    case Retenu = 'retenu';
    case Reserve = 'reserve';
    case NonRetenu = 'non_retenu';
    case Desiste = 'desiste';

    public function label(): string
    {
        return match ($this) {
            self::Recue => 'Reçue',
            self::EnExamen => 'En examen',
            self::Ecarte => 'Écarté à la présélection',
            self::Preselectionne => 'Présélectionné',
            self::Convoque => 'Convoqué',
            self::Retenu => 'Retenu',
            self::Reserve => 'Liste de réserve',
            self::NonRetenu => 'Non retenu',
            self::Desiste => 'Désisté',
        };
    }

    /** @return array<int, self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Recue => [self::EnExamen, self::Ecarte, self::Desiste],
            self::EnExamen => [self::Preselectionne, self::Ecarte, self::Desiste],
            self::Ecarte => [self::EnExamen],
            self::Preselectionne => [self::Convoque, self::Retenu, self::Reserve, self::EnExamen, self::NonRetenu, self::Desiste],
            self::Convoque => [self::Retenu, self::Reserve, self::NonRetenu, self::Desiste],
            self::Retenu => [self::Reserve, self::NonRetenu, self::Desiste],
            self::Reserve => [self::Retenu, self::NonRetenu, self::Desiste],
            self::NonRetenu => [self::Retenu, self::Reserve],
            self::Desiste => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** Transitions pour lesquelles un motif écrit est exigé. */
    public function requiresReason(self $to): bool
    {
        return $to === self::Ecarte || ($this === self::Ecarte && $to === self::EnExamen) || $this === self::NonRetenu;
    }

    public function isDecision(): bool
    {
        return in_array($this, [self::Retenu, self::Reserve, self::NonRetenu], true);
    }

    /** Dossiers encore « en lice » pour les épreuves et le classement final. */
    public static function inRace(): array
    {
        return [self::Preselectionne, self::Convoque, self::Retenu, self::Reserve, self::NonRetenu];
    }

    /** Dossiers soumis à l'évaluation du comité de présélection. */
    public static function screenable(): array
    {
        return [self::Recue, self::EnExamen, self::Ecarte, self::Preselectionne, self::Convoque, self::Retenu, self::Reserve, self::NonRetenu];
    }
}
