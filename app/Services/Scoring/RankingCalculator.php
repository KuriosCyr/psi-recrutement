<?php

namespace App\Services\Scoring;

/**
 * Toutes les règles de calcul du recrutement, sans base de données.
 * Expliquées en français simple dans docs/REGLES-DE-CALCUL.md.
 *
 * Convention : les notes sur 100 sont arrondies à deux décimales.
 * « null » signifie « pas encore calculable » (il manque des notes).
 */
final class RankingCalculator
{
    public const EN_ATTENTE = 'en_attente';

    public const CONFORME = 'conforme';

    public const ECARTE = 'ecarte';

    public const ARBITRAGE = 'arbitrage';

    /**
     * Règle 1 — Un critère éliminatoire.
     * Écarté si la majorité des évaluateurs dit « non ». Égalité = arbitrage (pas écarté).
     *
     * @param  array<int|string, bool>  $votes  true = « oui, le critère est rempli »
     */
    public function eliminatoryOutcome(array $votes): string
    {
        if ($votes === []) {
            return self::EN_ATTENTE;
        }
        $no = count(array_filter($votes, fn (bool $v) => $v === false));
        $yes = count($votes) - $no;

        return match (true) {
            $no > $yes => self::ECARTE,
            $no === $yes => self::ARBITRAGE,
            default => self::CONFORME,
        };
    }

    /**
     * Verdict sur l'ensemble des critères éliminatoires d'un dossier.
     * Un seul critère « écarté » suffit à écarter le dossier.
     *
     * @param  array<int|string, array<int|string, bool>>  $votesByCriterion
     */
    public function eliminatoryVerdict(array $votesByCriterion): string
    {
        $outcomes = array_map(fn (array $votes) => $this->eliminatoryOutcome($votes), $votesByCriterion);

        foreach ([self::ECARTE, self::ARBITRAGE, self::EN_ATTENTE] as $priority) {
            if (in_array($priority, $outcomes, true)) {
                return $priority;
            }
        }

        return self::CONFORME;
    }

    /**
     * Règle 2 — Note de présélection sur 100.
     * Pour chaque critère : moyenne des évaluateurs ÷ barème × poids. Somme ÷ total des poids × 100.
     *
     * @param  array<int|string, array{max: float|int, weight: float|int, scores: array<int|string, float|int>}>  $criteria
     * @return float|null null tant qu'un critère n'a reçu aucune note
     */
    public function screeningScore(array $criteria): ?float
    {
        $totalWeight = array_sum(array_column($criteria, 'weight'));
        if ($criteria === [] || $totalWeight <= 0) {
            return null;
        }

        $sum = 0.0;
        foreach ($criteria as $criterion) {
            if ($criterion['scores'] === [] || $criterion['max'] <= 0) {
                return null;
            }
            $mean = array_sum($criterion['scores']) / count($criterion['scores']);
            $sum += $this->ratio($mean, $criterion['max']) * $criterion['weight'];
        }

        return round($sum / $totalWeight * 100, 2);
    }

    /**
     * Écart entre évaluateurs sur un critère, en pourcentage du barème.
     *
     * @param  array<int|string, float|int>  $scores
     */
    public function spreadPercent(array $scores, float|int $max): float
    {
        if (count($scores) < 2 || $max <= 0) {
            return 0.0;
        }

        return round((max($scores) - min($scores)) / $max * 100, 2);
    }

    /**
     * Un écart est « important » quand il atteint le seuil paramétré (30 % du barème par défaut).
     *
     * @param  array<int|string, float|int>  $scores
     */
    public function hasDiscrepancy(array $scores, float|int $max, float|int $thresholdPercent): bool
    {
        return count($scores) >= 2 && $this->spreadPercent($scores, $max) >= $thresholdPercent;
    }

    /**
     * Règle 3 — Note des épreuves sur 100.
     * Épreuves pondérées. Absent = 0. Sous le seuil d'une épreuve = non classable.
     *
     * @param  array<int|string, array{max: float|int, weight: float|int, threshold?: float|int|null, score?: float|int|null, absent?: bool}>  $tests
     * @return array{score: float|null, classable: bool, complete: bool, reasons: array<int, int|string>}
     *                                                                                                    reasons = clés des épreuves qui rendent le candidat non classable
     */
    public function testsScore(array $tests): array
    {
        $totalWeight = array_sum(array_column($tests, 'weight'));
        if ($tests === [] || $totalWeight <= 0) {
            return ['score' => null, 'classable' => true, 'complete' => true, 'reasons' => []];
        }

        $sum = 0.0;
        $complete = true;
        $reasons = [];
        foreach ($tests as $key => $test) {
            $absent = $test['absent'] ?? false;
            $score = $absent ? 0.0 : ($test['score'] ?? null);
            if ($score === null) {
                $complete = false;

                continue;
            }
            $sum += $this->ratio($score, $test['max']) * $test['weight'];

            $threshold = $test['threshold'] ?? null;
            if ($threshold !== null && $score < $threshold) {
                $reasons[] = $key;
            }
        }

        return [
            'score' => $complete ? round($sum / $totalWeight * 100, 2) : null,
            'classable' => $reasons === [],
            'complete' => $complete,
            'reasons' => $reasons,
        ];
    }

    /**
     * Règle 4 — Note finale = présélection × poids + épreuves × poids (30 % / 70 % par défaut).
     * S'il n'y a pas d'épreuve (ou pas de grille), la note finale est celle de la seule partie existante.
     */
    public function finalScore(
        ?float $screening,
        ?float $tests,
        float|int $screeningWeight = 30,
        float|int $testsWeight = 70,
        bool $hasScreening = true,
        bool $hasTests = true,
    ): ?float {
        if ($hasScreening && $hasTests) {
            $total = $screeningWeight + $testsWeight;
            if ($screening === null || $tests === null || $total <= 0) {
                return null;
            }

            return round(($screening * $screeningWeight + $tests * $testsWeight) / $total, 2);
        }
        if ($hasScreening) {
            return $screening;
        }

        return $hasTests ? $tests : null;
    }

    /**
     * Règle 5 — Classement. Ex aequo = même rang ; le rang suivant saute (1, 1, 3).
     *
     * @param  array<int|string, float|null>  $finals  note finale par dossier (null = non classé)
     * @return array<int|string, int> rang par dossier, pour les seuls dossiers notés
     */
    public function rank(array $finals): array
    {
        $scored = array_map(fn ($v) => round((float) $v, 2), array_filter($finals, fn ($v) => $v !== null));
        arsort($scored, SORT_NUMERIC);

        $ranks = [];
        $position = 0;
        $previous = null;
        $rank = 0;
        foreach ($scored as $id => $score) {
            $position++;
            if ($previous === null || abs($score - $previous) > 0.00001) {
                $rank = $position;
                $previous = $score;
            }
            $ranks[$id] = $rank;
        }

        return $ranks;
    }

    /** Proportion du barème obtenue, bornée entre 0 et 1. */
    private function ratio(float|int $score, float|int $max): float
    {
        return $max > 0 ? min(1.0, max(0.0, $score / $max)) : 0.0;
    }
}
