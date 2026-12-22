<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Enums\PublicStatus;
use App\Exceptions\InvalidTransitionException;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Scoring\PostingScoreService;
use Illuminate\Support\Facades\DB;

/**
 * Seul point d'entrée pour changer le statut d'un dossier.
 * Refuse les transitions non prévues et journalise : qui, quand, motif.
 */
class ApplicationStateMachine
{
    public function __construct(private PostingScoreService $scores) {}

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
        if ($reason === null && $this->needsReason($application, $to)) {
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
                $application->active_key = null;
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

    /**
     * Désistement demandé par le candidat. Un dossier déjà écarté garde son statut interne : le refuser, ou retirer
     * le bouton, apprendrait au candidat une décision qui ne lui a pas été communiquée.
     */
    public function withdraw(Application $application): void
    {
        if ($application->publicStatus() === PublicStatus::Clos) {
            throw new InvalidTransitionException('Cette candidature est close : le désistement n\'est plus possible.');
        }
        if ($application->status->canTransitionTo(ApplicationStatus::Desiste)) {
            $this->transition($application, ApplicationStatus::Desiste, null, 'Désistement du candidat', 'Candidat');

            return;
        }
        $application->forceFill(['withdrawn_at' => now(), 'active_key' => null])->save();
        AuditLog::record('dossier.desistement', $application, "Le candidat du dossier {$application->reference} se désiste (statut inchangé : {$application->status->label()})");
    }

    /** Motif écrit exigé : retour sur un refus, dossier écarté, ou présélection alors que des évaluateurs n'ont pas noté. */
    public function needsReason(Application $application, ApplicationStatus $to): bool
    {
        return $application->status->requiresReason($to)
            || ($to === ApplicationStatus::Preselectionne && ($this->evaluation($application)['missing'] ?? []) !== []);
    }

    private function evaluation(Application $application): ?array
    {
        return $this->scores->screening($application->posting, [$application->status], $application->id)->first();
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
        if ($application->withdrawn_at !== null) {
            return 'Ce candidat s\'est désisté : son dossier ne peut plus avancer.';
        }

        return match ($to) {
            ApplicationStatus::Preselectionne => match (true) {
                ! in_array($stage, [PostingStatus::Preselection, PostingStatus::Epreuves, PostingStatus::Deliberation], true) => 'La présélection de cet avis n\'est pas encore ouverte.',
                ($this->evaluation($application)['evaluators'] ?? 0) === 0 => 'Aucun évaluateur n\'a noté ce dossier : il ne peut pas être présélectionné.',
                default => null,
            },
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
