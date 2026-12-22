<?php

namespace App\Services;

use App\Enums\TestType;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\InterviewQuestion;
use App\Models\InterviewScore;
use App\Models\JobPosting;
use App\Models\QcmAttempt;
use App\Models\Test;
use App\Models\TestParticipation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Gel des règles de calcul : dès la première note, poids, seuils et barèmes ne changent plus.
 * Seul le DRH peut les corriger, avec un motif, et la correction est tracée avant / après.
 */
class ScoringRules
{
    /** Champs d'une épreuve qui entrent dans le calcul. */
    public const TEST_FIELDS = ['max_score', 'weight', 'eliminatory_threshold'];

    /** À la première note : les valeurs en vigueur sont copiées dans l'avis, à l'abri des paramètres généraux. */
    public function lock(JobPosting $posting): void
    {
        if ($posting->rules_locked_at !== null) {
            return;
        }
        $posting->forceFill(['settings' => $posting->scoringSettings(), 'rules_locked_at' => now()])->save();
        AuditLog::record('avis.regles_figees', $posting, "Règles de calcul de {$posting->reference} figées (première note saisie)", $posting->settings);
    }

    /**
     * Poids et seuils à enregistrer. Sur un avis figé, un champ laissé vide garde sa valeur.
     *
     * @param  array<string, float>|null  $requested
     * @return array<string, float>|null
     */
    public function resolveSettings(JobPosting $posting, ?array $requested, User $user, ?string $reason): ?array
    {
        if ($posting->rules_locked_at === null) {
            return $requested;
        }
        $current = $posting->scoringSettings();
        $new = [...$current, ...($requested ?? [])];
        $changes = $this->changes($current, $new);
        if ($changes === []) {
            return $current;
        }
        $this->authorizeChange($user, $reason);
        if (abs($new['poids_preselection'] + $new['poids_epreuves'] - 100) > 0.001) {
            throw ValidationException::withMessages(['settings.poids_epreuves' => 'Les deux poids doivent faire 100 % au total.']);
        }
        AuditLog::record('avis.regles', $posting, "Règles de calcul de {$posting->reference} modifiées après les premières notes", ['motif' => $reason, 'changements' => $changes]);

        return $new;
    }

    /** Contrôle et trace la modification des règles d'une épreuve. À appeler avant l'enregistrement. */
    public function checkTestChange(Test $test, array $data, User $user, ?string $reason): void
    {
        $changes = $this->changes($test->only(self::TEST_FIELDS), array_intersect_key($data, array_flip(self::TEST_FIELDS)));
        if ($changes === []) {
            return;
        }
        // Toutes les épreuves de l'avis se figent ensemble : le poids de l'une change l'effet des notes de l'autre.
        if ($this->testsScored($test->posting)) {
            $this->authorizeChange($user, $reason);
            if (isset($changes['max_score'])) {
                $this->guardMaxScore($test, (float) $data['max_score']);
            }
        }
        AuditLog::record('epreuve.regles', $test, "Règles de l'épreuve « {$test->title} » ({$test->posting->reference}) modifiées", array_filter(['motif' => $reason, 'changements' => $changes]));
    }

    /** Une note, une absence ou un QCM commencé existe-t-il déjà pour cet avis ? */
    public function testsScored(JobPosting $posting): bool
    {
        $testIds = $posting->tests()->select('id');

        return TestParticipation::query()->whereIn('test_id', $testIds)->where(fn ($q) => $q->whereNotNull('score')->orWhere('absent', true))->exists()
            || QcmAttempt::query()->whereHas('participation', fn ($q) => $q->whereIn('test_id', $testIds))->exists()
            || InterviewScore::query()->whereIn('interview_question_id', InterviewQuestion::query()->whereIn('test_id', $testIds)->select('id'))->exists();
    }

    private function guardMaxScore(Test $test, float $max): void
    {
        $scored = $test->participations()->whereNotNull('score');
        if (($test->type === TestType::Qcm || $test->interviewQuestions()->exists()) && (clone $scored)->exists()) {
            throw new BusinessRuleException('Le barème de cette épreuve ne peut plus changer : ses notes ont été calculées avec lui. Ajustez plutôt son poids.');
        }
        if ((clone $scored)->where('score', '>', $max)->exists()) {
            throw new BusinessRuleException('Ce barème est inférieur à une note déjà saisie. Corrigez d\'abord les notes.');
        }
    }

    private function authorizeChange(User $user, ?string $reason): void
    {
        if (! $user->isDrh()) {
            throw new BusinessRuleException('Des notes ont déjà été saisies : les règles de calcul sont figées. Seul le DRH peut les corriger, avec un motif.');
        }
        if (trim((string) $reason) === '') {
            throw ValidationException::withMessages(['rules_reason' => 'Des notes existent déjà : indiquez pourquoi vous changez les règles de calcul.']);
        }
    }

    /** @return array<string, array{avant: float|null, apres: float|null}> */
    private function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $key => $value) {
            $old = isset($before[$key]) ? (float) $before[$key] : null;
            $new = $value === null || $value === '' ? null : (float) $value;
            if ($old !== $new) {
                $changes[$key] = ['avant' => $old, 'apres' => $new];
            }
        }

        return $changes;
    }
}
