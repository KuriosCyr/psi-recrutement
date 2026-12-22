<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\JobPosting;
use App\Models\QcmAttempt;
use App\Models\TestParticipation;
use Illuminate\Database\UniqueConstraintViolationException;

/** QCM en ligne : une seule tentative, chronométrée, corrigée automatiquement. */
class QcmService
{
    /** Tolérance (secondes) pour l'envoi des réponses après la fin du temps, à cause des connexions lentes. */
    public const GRACE_SECONDS = 60;

    public function __construct(private ScoringRules $rules) {}

    public function guardAvailable(TestParticipation $participation): void
    {
        $test = $participation->test;
        if ($participation->convoked_at === null || $participation->application->status !== ApplicationStatus::Convoque) {
            throw new BusinessRuleException('Ce test n\'est pas accessible.');
        }
        if ($test->posting->status !== PostingStatus::Epreuves) {
            throw new BusinessRuleException('Ce test n\'est pas ouvert actuellement.');
        }
        if ($test->scheduled_at !== null && $test->scheduled_at->isFuture()) {
            throw new BusinessRuleException('Ce test ouvrira le '.$test->scheduled_at->translatedFormat('l j F Y à H\hi').'.');
        }
    }

    public function start(TestParticipation $participation): QcmAttempt
    {
        $this->guardAvailable($participation);
        if ($participation->attempt) {
            throw new BusinessRuleException('Vous avez déjà commencé ce test : une seule tentative est autorisée.');
        }
        try {
            return $participation->attempt()->create([
                'started_at' => now(),
                'deadline_at' => now()->addMinutes(max(1, (int) $participation->test->duration_minutes)),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException('Vous avez déjà commencé ce test : une seule tentative est autorisée.');
        }
    }

    /**
     * @param  array<int, int|string|null>  $answers  indice de l'option choisie, par identifiant de question
     */
    public function submit(QcmAttempt $attempt, array $answers): QcmAttempt
    {
        if ($attempt->submitted_at !== null) {
            throw new BusinessRuleException('Vos réponses ont déjà été enregistrées.');
        }
        if ($attempt->participation->test->posting->status !== PostingStatus::Epreuves) {
            throw new BusinessRuleException('Ce test est clos : vos réponses ne peuvent plus être enregistrées.');
        }
        $late = now()->gt($attempt->deadline_at->addSeconds(self::GRACE_SECONDS));

        return $this->finalize($attempt, $late ? [] : $answers);
    }

    /** Clôture les tentatives dont le temps est écoulé sans envoi : note zéro. */
    public function finalizeExpired(): int
    {
        $expired = QcmAttempt::query()->whereNull('submitted_at')->where('deadline_at', '<', now()->subSeconds(self::GRACE_SECONDS))
            // Un avis terminé ou annulé ne change plus.
            ->whereHas('participation.test.posting', fn ($q) => $q->whereIn('status', [PostingStatus::Epreuves, PostingStatus::Deliberation]))
            ->with('participation.test')->get();
        $expired->each(fn (QcmAttempt $attempt) => $this->finalize($attempt, []));

        return $expired->count();
    }

    /** Candidats en train de composer sur cet avis. */
    public function running(JobPosting $posting): int
    {
        return QcmAttempt::query()->whereNull('submitted_at')->whereHas('participation.test', fn ($q) => $q->where('job_posting_id', $posting->id))->count();
    }

    /** Correction automatique : points des bonnes réponses ÷ total des points × barème de l'épreuve. */
    private function finalize(QcmAttempt $attempt, array $answers): QcmAttempt
    {
        $test = $attempt->participation->test;
        $questions = $test->qcmQuestions;
        $total = $questions->sum('points');
        $earned = $questions->filter(fn ($q) => isset($answers[$q->id]) && $answers[$q->id] !== '' && (int) $answers[$q->id] === $q->correct_option)->sum('points');
        $score = $total > 0 ? round($earned / $total * $test->max_score, 2) : 0.0;

        $attempt->update([
            'submitted_at' => now(),
            'answers' => collect($answers)->only($questions->pluck('id'))->map(fn ($v) => $v === null || $v === '' ? null : (int) $v)->all(),
            'score' => $score,
        ]);
        $attempt->participation->update(['score' => $score]);
        $this->rules->lock($test->posting);

        return $attempt;
    }
}
