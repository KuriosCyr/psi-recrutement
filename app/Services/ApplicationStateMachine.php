<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Exceptions\InvalidTransitionException;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Seul point d'entrée pour changer le statut d'un dossier.
 * Refuse les transitions non prévues et journalise : qui, quand, motif.
 */
class ApplicationStateMachine
{
    public function transition(
        Application $application,
        ApplicationStatus $to,
        ?User $actor = null,
        ?string $reason = null,
        string $actorLabel = 'Système',
    ): Application {
        $from = $application->status;
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        if ($application->posting->isFrozen()) {
            throw new InvalidTransitionException('L\'avis est clos : les dossiers ne peuvent plus être modifiés.');
        }
        if ($from === $to) {
            throw new InvalidTransitionException("Le dossier est déjà au statut « {$to->label()} ».");
        }
        if (! $from->canTransitionTo($to)) {
            throw new InvalidTransitionException("Passage de « {$from->label()} » à « {$to->label()} » non autorisé.");
        }
        if ($blocker = $this->blocker($application, $to)) {
            throw new InvalidTransitionException($blocker);
        }
        if ($from->requiresReason($to) && $reason === null) {
            throw new InvalidTransitionException("Un motif est obligatoire pour passer de « {$from->label()} » à « {$to->label()} ».");
        }

        return DB::transaction(function () use ($application, $from, $to, $actor, $reason, $actorLabel) {
            $application->status = $to;
            if ($to->isDecision()) {
                $application->decided_at = now();
            }
            if ($to !== ApplicationStatus::Reserve) {
                $application->reserve_rank = null;
            }
            if ($to === ApplicationStatus::Desiste) {
                $application->withdrawn_at = now();
            }
            $application->save();

            $application->statusLogs()->create([
                'from_status' => $from->value,
                'to_status' => $to->value,
                'user_id' => $actor?->id,
                'actor' => $actor?->name ?? $actorLabel,
                'reason' => $reason,
            ]);

            AuditLog::record('dossier.statut', $application, "Dossier {$application->reference} : {$from->label()} → {$to->label()}", array_filter([
                'de' => $from->value, 'vers' => $to->value, 'motif' => $reason,
            ]));

            return $application;
        });
    }

    public function can(Application $application, ApplicationStatus $to): bool
    {
        return ! $application->posting->isFrozen() && $application->status->canTransitionTo($to) && $this->blocker($application, $to) === null;
    }

    /** Un statut n'est possible qu'à la bonne étape de l'avis. Retourne la raison du refus, ou null. */
    private function blocker(Application $application, ApplicationStatus $to): ?string
    {
        $posting = $application->posting;
        $stage = $posting->status;

        return match ($to) {
            ApplicationStatus::Preselectionne => in_array($stage, [PostingStatus::Preselection, PostingStatus::Epreuves, PostingStatus::Deliberation], true)
                ? null : 'La présélection de cet avis n\'est pas encore ouverte.',
            ApplicationStatus::Convoque => $application->participations()->whereNotNull('convoked_at')->exists()
                ? null : 'Convoquez ce candidat depuis la page de l\'épreuve : le statut suivra.',
            ApplicationStatus::Retenu, ApplicationStatus::Reserve => match (true) {
                $stage !== PostingStatus::Deliberation => 'Retenir un candidat ou l\'inscrire sur la liste de réserve se fait à l\'étape « Délibération ».',
                $application->status === ApplicationStatus::Preselectionne && $posting->tests()->exists() => 'Ce candidat n\'a été convoqué à aucune épreuve de cet avis.',
                default => null,
            },
            ApplicationStatus::NonRetenu => in_array($stage, [PostingStatus::Epreuves, PostingStatus::Deliberation], true)
                ? null : 'Un candidat n\'est déclaré non retenu qu\'à partir de l\'étape « Épreuves ».',
            default => null,
        };
    }
}
