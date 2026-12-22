<?php

namespace App\Services\Scoring;

use App\Enums\ApplicationStatus;
use App\Enums\CommitteeRole;
use App\Enums\CriterionType;
use App\Enums\TestType;
use App\Models\Application;
use App\Models\InterviewQuestion;
use App\Models\InterviewScore;
use App\Models\JobPosting;
use App\Models\Test;
use App\Models\TestParticipation;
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
     * @return Collection<int, array{application: Application, verdict: string, score: float|null, criteria: array, discrepancy: bool, suggestion: string, conflicts: int, evaluators: int, expected: int, missing: array<int, int>}>
     */
    public function screening(JobPosting $posting, ?array $statuses = null, ?int $applicationId = null): Collection
    {
        $criteria = $posting->criteria()->get();
        $spreadThreshold = $posting->setting('seuil_ecart');
        $cut = $posting->setting('seuil_preselection');
        $scorers = $posting->committeeMembers()->where('role', '!=', CommitteeRole::Observateur)->pluck('user_id')->all();

        return $posting->applications()
            ->whereIn('status', $statuses ?? ApplicationStatus::screenable())
            ->when($applicationId, fn ($q) => $q->whereKey($applicationId))
            ->with(['scores', 'conflictDeclarations'])
            ->orderBy('last_name')->orderBy('first_name')->get()
            ->map(function (Application $application) use ($criteria, $spreadThreshold, $cut, $scorers) {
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
                // Tant qu'un membre attendu (hors conflit d'intérêts) n'a pas noté, la note est provisoire : pas de proposition.
                $evaluators = $scores->pluck('user_id')->unique()->count();
                $jury = array_values(array_diff($scorers, $conflicted));
                $missing = array_values(array_diff($jury, $scores->pluck('user_id')->all()));

                return [
                    'application' => $application,
                    'verdict' => $verdict,
                    'score' => $score,
                    'criteria' => $detail,
                    'discrepancy' => collect($detail)->contains('discrepancy', true),
                    'suggestion' => match (true) {
                        $missing !== [], $verdict === RankingCalculator::EN_ATTENTE, $noted !== [] && $score === null => 'incomplet',
                        $verdict === RankingCalculator::ECARTE => 'ecarter',
                        $verdict === RankingCalculator::ARBITRAGE => 'arbitrage',
                        $noted === [] => 'preselectionner',
                        default => $score >= $cut ? 'preselectionner' : 'ecarter',
                    },
                    'conflicts' => count($conflicted),
                    'evaluators' => $evaluators,
                    'expected' => count($jury),
                    'jury' => $jury,
                    'missing' => $missing,
                ];
            });
    }

    /**
     * Classement final des dossiers encore en lice (présélectionnés, convoqués ou déjà décidés).
     * Chaque ligne : notes de présélection et d'épreuves sur 100, note finale, rang, motifs de non-classement.
     *
     * @return Collection<int, array{application: Application, screening: float|null, tests: array, tests_score: float|null, final: float|null, classable: bool, complete: bool, reasons: array<int, string>, missing: array<int, string>, rank: int|null}>
     */
    public function ranking(JobPosting $posting): Collection
    {
        $settings = $posting->scoringSettings();
        $tests = $posting->tests()->get();
        $hasScreening = $posting->criteria()->where('type', CriterionType::Note)->exists();
        $hasTests = $tests->isNotEmpty();
        $participations = TestParticipation::query()->whereIn('test_id', $tests->pluck('id'))->get()->groupBy('application_id');

        $interviewers = $this->interviewers($tests);

        $rows = $this->screening($posting, ApplicationStatus::inRace())->map(function (array $row) use ($tests, $participations, $settings, $hasScreening, $hasTests, $interviewers) {
            $missing = $row['missing'] === [] ? [] : ['Présélection : '.$this->turnout($row['expected'] - count($row['missing']), $row['expected'])];
            $mine = $participations->get($row['application']->id, collect())->keyBy('test_id');
            $input = [];
            $detail = [];
            foreach ($tests as $test) {
                $p = $mine->get($test->id);
                $input[$test->id] = ['max' => $test->max_score, 'weight' => $test->weight, 'threshold' => $test->eliminatory_threshold, 'score' => $p?->score, 'absent' => (bool) $p?->absent];
                $detail[$test->id] = ['score' => $p?->score, 'absent' => (bool) $p?->absent];
                // Entretien noté sur grille : la moyenne reste provisoire tant qu'un membre attendu n'a pas rempli la sienne.
                if ($interviewers->has($test->id) && ! $p?->absent) {
                    $done = count(array_intersect($row['jury'], $interviewers[$test->id]->get($row['application']->id, [])));
                    if ($done < count($row['jury'])) {
                        $missing[] = "{$test->title} : ".$this->turnout($done, count($row['jury']));
                    }
                }
            }
            $result = $this->calculator->testsScore($input);

            return [
                'application' => $row['application'],
                'screening' => $row['score'],
                'tests' => $detail,
                'tests_score' => $result['score'],
                // Sous le seuil d'une épreuve : non classable, donc pas de note finale.
                'final' => $result['classable']
                    ? $this->calculator->finalScore($row['score'], $result['score'], $settings['poids_preselection'], $settings['poids_epreuves'], $hasScreening, $hasTests)
                    : null,
                'classable' => $result['classable'],
                'complete' => $result['complete'] && $missing === [] && (! $hasScreening || $row['score'] !== null),
                'missing' => $missing,
                'reasons' => $tests->whereIn('id', $result['reasons'])->pluck('title')->values()->all(),
                'rank' => null,
            ];
        });

        $ranks = $this->calculator->rank($rows->mapWithKeys(fn ($r) => [$r['application']->id => $r['final']])->all());

        return $rows->map(fn ($r) => [...$r, 'rank' => $ranks[$r['application']->id] ?? null])
            ->sortBy(fn ($r) => [$r['rank'] ?? PHP_INT_MAX, $r['application']->full_name])->values();
    }

    private function turnout(int $done, int $expected): string
    {
        return "{$done} évaluateur".($done > 1 ? 's' : '')." sur {$expected}";
    }

    /**
     * Membres ayant rempli la grille, par épreuve puis par dossier. Seuls les entretiens notés sur grille y figurent.
     *
     * @param  Collection<int, Test>  $tests
     * @return Collection<int, Collection<int, array<int, int>>>
     */
    private function interviewers(Collection $tests): Collection
    {
        $questions = InterviewQuestion::query()->whereIn('test_id', $tests->where('type', TestType::Entretien)->pluck('id'))->pluck('test_id', 'id');
        $scores = InterviewScore::query()->whereIn('interview_question_id', $questions->keys())->get(['interview_question_id', 'application_id', 'user_id']);

        return $questions->unique()->mapWithKeys(fn ($testId) => [
            $testId => $scores->filter(fn ($s) => $questions[$s->interview_question_id] === $testId)
                ->groupBy('application_id')->map(fn ($rows) => $rows->pluck('user_id')->unique()->values()->all()),
        ]);
    }
}
