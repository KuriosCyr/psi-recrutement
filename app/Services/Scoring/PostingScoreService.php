<?php

namespace App\Services\Scoring;

use App\Enums\ApplicationStatus;
use App\Enums\CriterionType;
use App\Models\Application;
use App\Models\JobPosting;
use Illuminate\Support\Collection;

/** Charge les notes d'un avis et applique les règles de RankingCalculator. */
class PostingScoreService
{
    public function __construct(private RankingCalculator $calculator) {}

    /**
     * Synthèse de présélection, un élément par dossier. Réservée au RH et au DRH :
     * elle contient les notes de tous les évaluateurs.
     *
     * @param  array<int, ApplicationStatus>|null  $statuses
     * @return Collection<int, array{application: Application, verdict: string, score: float|null, criteria: array, discrepancy: bool, suggestion: string, conflicts: int, evaluators: int}>
     */
    public function screening(JobPosting $posting, ?array $statuses = null): Collection
    {
        $criteria = $posting->criteria()->get();
        $spreadThreshold = $posting->setting('seuil_ecart');
        $cut = $posting->setting('seuil_preselection');

        return $posting->applications()
            ->whereIn('status', $statuses ?? ApplicationStatus::screenable())
            ->with(['scores', 'conflictDeclarations'])
            ->orderBy('last_name')->orderBy('first_name')->get()
            ->map(function (Application $application) use ($criteria, $spreadThreshold, $cut) {
                // Les notes d'un membre en conflit d'intérêts ne comptent jamais.
                $conflicted = $application->conflictDeclarations->where('has_conflict', true)->pluck('user_id')->all();
                $scores = $application->scores->reject(fn ($s) => in_array($s->user_id, $conflicted, true));

                $votes = [];
                $noted = [];
                $detail = [];
                foreach ($criteria as $criterion) {
                    $rows = $scores->where('screening_criterion_id', $criterion->id);
                    if ($criterion->type === CriterionType::Eliminatoire) {
                        $values = $rows->filter(fn ($s) => $s->passed !== null)->mapWithKeys(fn ($s) => [$s->user_id => (bool) $s->passed])->all();
                        $votes[$criterion->id] = $values;
                        $detail[$criterion->id] = [
                            'type' => 'eliminatoire',
                            'outcome' => $this->calculator->eliminatoryOutcome($values),
                            'values' => $values,
                            'discrepancy' => count(array_unique($values)) > 1,
                        ];
                    } else {
                        $values = $rows->filter(fn ($s) => $s->score !== null)->mapWithKeys(fn ($s) => [$s->user_id => (float) $s->score])->all();
                        $noted[$criterion->id] = ['max' => $criterion->max_score, 'weight' => $criterion->weight, 'scores' => $values];
                        $detail[$criterion->id] = [
                            'type' => 'note',
                            'mean' => $values ? round(array_sum($values) / count($values), 2) : null,
                            'values' => $values,
                            'spread' => $this->calculator->spreadPercent($values, $criterion->max_score),
                            'discrepancy' => $this->calculator->hasDiscrepancy($values, $criterion->max_score, $spreadThreshold),
                        ];
                    }
                }

                $verdict = $this->calculator->eliminatoryVerdict($votes);
                $score = $this->calculator->screeningScore($noted);

                return [
                    'application' => $application,
                    'verdict' => $verdict,
                    'score' => $score,
                    'criteria' => $detail,
                    'discrepancy' => collect($detail)->contains('discrepancy', true),
                    'suggestion' => match (true) {
                        $verdict === RankingCalculator::ECARTE => 'ecarter',
                        $verdict === RankingCalculator::ARBITRAGE => 'arbitrage',
                        $verdict === RankingCalculator::EN_ATTENTE, $noted !== [] && $score === null => 'incomplet',
                        $noted === [] => 'preselectionner',
                        default => $score >= $cut ? 'preselectionner' : 'ecarter',
                    },
                    'conflicts' => count($conflicted),
                    'evaluators' => $scores->pluck('user_id')->unique()->count(),
                ];
            });
    }
}
