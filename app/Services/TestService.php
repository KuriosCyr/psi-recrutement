<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Enums\TestType;
use App\Exceptions\BusinessRuleException;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\ConflictDeclaration;
use App\Models\InterviewScore;
use App\Models\Test;
use App\Models\TestParticipation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Épreuves : convocations, rappels, saisie des notes, grille d'entretien. */
class TestService
{
    public function __construct(private ApplicationStateMachine $machine, private ScoringRules $rules) {}

    /**
     * Convoque des candidats présélectionnés à une épreuve et leur envoie l'e-mail de convocation.
     *
     * @param  array<int, int>  $applicationIds
     * @return int nombre de candidats convoqués
     */
    public function convoke(Test $test, array $applicationIds, User $user): int
    {
        $posting = $test->posting;
        if ($posting->status !== PostingStatus::Epreuves) {
            throw new BusinessRuleException('Passez l\'avis à l\'étape « Épreuves » avant de convoquer des candidats.');
        }
        if ($test->type !== TestType::Qcm && $test->scheduled_at === null) {
            throw new BusinessRuleException('Indiquez la date de l\'épreuve avant d\'envoyer les convocations.');
        }
        if ($test->type === TestType::Qcm && $test->qcmQuestions()->doesntExist()) {
            throw new BusinessRuleException('Choisissez les questions du QCM avant de convoquer des candidats.');
        }

        $applications = $posting->applications()->whereIn('id', $applicationIds)
            ->whereIn('status', [ApplicationStatus::Preselectionne, ApplicationStatus::Convoque])->get();
        $count = 0;

        foreach ($applications as $application) {
            DB::transaction(function () use ($test, $application, $user, $posting, &$count) {
                $participation = TestParticipation::query()->firstOrCreate(
                    ['test_id' => $test->id, 'application_id' => $application->id],
                    ['qcm_token' => $test->type === TestType::Qcm ? Str::random(48) : null],
                );
                if ($participation->convoked_at !== null) {
                    return; // Déjà convoqué : pas de second e-mail.
                }
                $participation->update(['convoked_at' => now()]);
                if ($application->status === ApplicationStatus::Preselectionne) {
                    $this->machine->transition($application->setRelation('posting', $posting), ApplicationStatus::Convoque, $user, "Convocation : {$test->title}");
                }
                Notifier::send($application->email, 'convocation', $this->mailData($test, $application, $participation));
                $count++;
            });
        }
        if ($count) {
            AuditLog::record('epreuve.convocation', $test, "{$count} candidat(s) convoqué(s) à « {$test->title} » ({$posting->reference})");
        }

        return $count;
    }

    /** Rappel la veille de l'épreuve. Retourne le nombre de rappels envoyés. */
    public function sendReminders(): int
    {
        $sent = 0;
        $participations = TestParticipation::query()->whereNotNull('convoked_at')->whereNull('reminder_sent_at')
            ->whereHas('test', fn ($q) => $q->whereBetween('scheduled_at', [now()->addDay()->startOfDay(), now()->addDay()->endOfDay()])
                ->whereHas('posting', fn ($p) => $p->whereNotIn('status', [PostingStatus::Termine, PostingStatus::Annule])))
            ->whereHas('application', fn ($q) => $q->where('status', ApplicationStatus::Convoque))
            ->with(['test.posting', 'application'])->get();

        foreach ($participations as $participation) {
            $sent += (int) Notifier::send($participation->application->email, 'rappel_convocation', $this->mailData($participation->test, $participation->application, $participation));
            $participation->update(['reminder_sent_at' => now()]);
        }

        return $sent;
    }

    /**
     * Saisie en masse des notes d'une épreuve par le RH.
     *
     * @param  array<int, array{score?: float|string|null, absent?: bool, comment?: string|null}>  $results  par identifiant de dossier
     */
    public function saveResults(Test $test, array $results, User $user): int
    {
        if (! in_array($test->posting->status, [PostingStatus::Epreuves, PostingStatus::Deliberation], true)) {
            throw new BusinessRuleException('Les notes ne se saisissent qu\'aux étapes « Épreuves » et « Délibération ».');
        }
        $gridBased = $test->type === TestType::Entretien && $test->interviewQuestions()->exists();
        $saved = 0;

        foreach ($test->participations()->whereIn('application_id', array_keys($results))->get() as $participation) {
            $input = $results[$participation->application_id];
            $absent = (bool) ($input['absent'] ?? false);
            $score = $input['score'] ?? null;
            $attributes = ['absent' => $absent, 'comment' => $input['comment'] ?? null, 'entered_by' => $user->id];

            // Entretien avec grille ou QCM : la note vient des membres ou de la correction automatique.
            if (! $gridBased && $test->type !== TestType::Qcm) {
                $attributes['score'] = $absent || $score === null || $score === '' ? null : (float) $score;
            } elseif ($absent) {
                $attributes['score'] = null;
            } elseif ($participation->absent) {
                // Absence cochée par erreur : la note est retrouvée à partir des grilles ou de la copie.
                $attributes['score'] = $gridBased ? $this->interviewAverage($test, $participation->application) : $participation->attempt?->score;
            }
            $participation->update($attributes);
            $saved++;
            if ($participation->absent || $participation->score !== null) {
                $this->rules->lock($test->posting);
            }
        }
        AuditLog::record('epreuve.notes', $test, "Notes de « {$test->title} » enregistrées pour {$saved} candidat(s)");

        return $saved;
    }

    /**
     * Notes d'un membre sur la grille d'entretien d'un candidat ; la moyenne des membres devient la note de l'épreuve.
     *
     * @param  array<int, array{score: float|string, comment?: string|null}>  $scores  par identifiant de question
     */
    public function saveInterviewScores(Test $test, Application $application, User $user, array $scores): void
    {
        if ($test->posting->status !== PostingStatus::Epreuves) {
            throw new BusinessRuleException('Les grilles d\'entretien ne se remplissent qu\'à l\'étape « Épreuves ».');
        }
        $participation = $test->participations()->where('application_id', $application->id)->whereNotNull('convoked_at')->first();
        if (! $participation) {
            throw new BusinessRuleException('Ce candidat n\'est pas convoqué à cet entretien.');
        }
        if ($participation->absent) {
            throw new BusinessRuleException('Ce candidat est noté absent à cet entretien.');
        }
        $declaration = ConflictDeclaration::query()->where('user_id', $user->id)->where('application_id', $application->id)->first();
        if (! $declaration) {
            throw new BusinessRuleException('Déclarez d\'abord si vous connaissez ce candidat (conflit d\'intérêts).');
        }
        if ($declaration->has_conflict) {
            throw new BusinessRuleException('Vous avez déclaré un conflit d\'intérêts : vous ne pouvez pas noter ce candidat.');
        }

        DB::transaction(function () use ($test, $application, $user, $scores, $participation) {
            foreach ($test->interviewQuestions as $question) {
                InterviewScore::query()->updateOrCreate(
                    ['interview_question_id' => $question->id, 'application_id' => $application->id, 'user_id' => $user->id],
                    ['score' => (float) $scores[$question->id]['score'], 'comment' => $scores[$question->id]['comment'] ?? null],
                );
            }
            $participation->update(['score' => $this->interviewAverage($test, $application)]);
            $this->rules->lock($test->posting);
        });
    }

    /** Recalcule les notes d'entretien d'un candidat, par exemple après le retrait des notes d'un membre en conflit. */
    public function refreshInterviewScores(Application $application): void
    {
        $participations = TestParticipation::query()->where('application_id', $application->id)->where('absent', false)
            ->whereHas('test', fn ($q) => $q->where('type', TestType::Entretien)->whereHas('interviewQuestions'))->with('test')->get();

        foreach ($participations as $participation) {
            $participation->update(['score' => $this->interviewAverage($participation->test, $application)]);
        }
    }

    /** Moyenne des membres, ramenée au barème de l'épreuve. Les membres en conflit ne comptent pas. */
    public function interviewAverage(Test $test, Application $application): ?float
    {
        $questions = $test->interviewQuestions;
        $maxTotal = $questions->sum('max_score');
        if ($maxTotal <= 0) {
            return null;
        }
        $conflicted = ConflictDeclaration::query()->where('application_id', $application->id)->where('has_conflict', true)->pluck('user_id');
        $totals = InterviewScore::query()->where('application_id', $application->id)
            ->whereIn('interview_question_id', $questions->pluck('id'))->whereNotIn('user_id', $conflicted)
            ->selectRaw('user_id, sum(score) as total')->groupBy('user_id')->pluck('total');

        return $totals->isEmpty() ? null : round($totals->avg() / $maxTotal * $test->max_score, 2);
    }

    private function mailData(Test $test, Application $application, TestParticipation $participation): array
    {
        $qcm = $test->type === TestType::Qcm;

        return [
            'prenom' => $application->first_name,
            'nom' => $application->last_name,
            'poste' => $test->posting->title,
            'epreuve' => $test->title,
            'date' => $test->scheduled_at?->translatedFormat('l j F Y à H\hi') ?? 'dès maintenant',
            'lieu' => $qcm ? 'En ligne' : ($test->location ?: ($test->visio_link ? 'En visioconférence : '.$test->visio_link : 'À préciser')),
            'consignes' => trim(($test->instructions ?? '').($qcm ? "\n\nAccès au test en ligne (une seule tentative, durée {$test->duration_minutes} minutes) : ".url("/qcm/{$participation->qcm_token}") : '')),
            'lien' => $application->candidate_id ? route('candidat.tableau') : route('suivi.show', [$application->reference, $application->tracking_token]),
        ];
    }
}
