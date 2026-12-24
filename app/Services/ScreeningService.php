<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\CommitteeRole;
use App\Enums\CriterionType;
use App\Enums\PostingStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\CommitteeMember;
use App\Models\ConflictDeclaration;
use App\Models\InterviewScore;
use App\Models\JobPosting;
use App\Models\ScreeningScore;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Travail du comité de présélection : conflits d'intérêts, notation, avancement, relances. */
class ScreeningService
{
    public function __construct(private TestService $tests, private ScoringRules $rules) {}

    /** Dossiers soumis à l'évaluation du comité : ceux en examen. */
    public function evaluable(JobPosting $posting): HasMany
    {
        return $posting->applications()->where('status', ApplicationStatus::EnExamen);
    }

    /**
     * Déclaration de conflit d'intérêts, obligatoire avant de noter.
     *
     * @param  array<int, array{has_conflict: bool, comment?: string|null}>  $declarations  par identifiant de dossier
     */
    public function declareConflicts(JobPosting $posting, User $user, array $declarations): void
    {
        DB::transaction(function () use ($posting, $user, $declarations) {
            $applications = $posting->applications()->whereIn('id', array_keys($declarations))->get();
            $existing = ConflictDeclaration::query()->where('user_id', $user->id)->whereIn('application_id', $applications->pluck('id'))->get()->keyBy('application_id');

            foreach ($applications as $application) {
                $hasConflict = (bool) $declarations[$application->id]['has_conflict'];
                $previous = $existing->get($application->id);

                if ($previous?->has_conflict && ! $hasConflict) {
                    throw new BusinessRuleException("Le conflit d'intérêts déclaré sur le dossier {$application->reference} ne peut être levé que par le RH.");
                }
                ConflictDeclaration::query()->updateOrCreate(
                    ['user_id' => $user->id, 'application_id' => $application->id],
                    ['job_posting_id' => $posting->id, 'has_conflict' => $hasConflict, 'comment' => $declarations[$application->id]['comment'] ?? null, 'declared_at' => $previous?->declared_at ?? now()],
                );

                if ($hasConflict && ! $previous?->has_conflict) {
                    // Les notes éventuellement déjà saisies sur ce candidat sont retirées, et c'est tracé.
                    $removed = ScreeningScore::query()->where('user_id', $user->id)->where('application_id', $application->id)->delete();
                    $removed += InterviewScore::query()->where('user_id', $user->id)->where('application_id', $application->id)->delete();
                    $this->tests->refreshInterviewScores($application);
                    AuditLog::record('conflit.declaration', $application, "{$user->name} déclare un conflit d'intérêts sur le dossier {$application->reference}", ['notes_retirees' => $removed]);
                }
            }
        });
    }

    public function liftConflict(ConflictDeclaration $declaration, User $hr, string $reason): void
    {
        if ($declaration->user_id === $hr->id) {
            throw new BusinessRuleException('Vous ne pouvez pas lever votre propre conflit d\'intérêts.');
        }
        $declaration->update(['has_conflict' => false, 'comment' => trim(($declaration->comment ? $declaration->comment.' — ' : '')."Levé par {$hr->name} : {$reason}")]);
        AuditLog::record('conflit.levee', $declaration->application, "Conflit d'intérêts de {$declaration->user->name} levé sur le dossier {$declaration->application->reference}", ['membre' => $declaration->user->name, 'motif' => $reason]);
    }

    /** Refuse la notation si une règle n'est pas respectée. */
    public function guardCanScore(Application $application, User $user): void
    {
        $posting = $application->posting;

        if ($posting->status !== PostingStatus::Preselection) {
            throw new BusinessRuleException('La présélection n\'est pas ouverte (ou est terminée) pour cet avis.');
        }
        if ($application->status !== ApplicationStatus::EnExamen) {
            throw new BusinessRuleException('Ce dossier n\'est plus en cours d\'examen.');
        }
        $declaration = ConflictDeclaration::query()->where('user_id', $user->id)->where('application_id', $application->id)->first();
        if (! $declaration) {
            throw new BusinessRuleException('Déclarez d\'abord si vous connaissez ce candidat (conflit d\'intérêts) avant de le noter.');
        }
        if ($declaration->has_conflict) {
            throw new BusinessRuleException('Vous avez déclaré un conflit d\'intérêts : vous ne pouvez pas noter ce candidat.');
        }
    }

    /**
     * Enregistre les notes d'un membre sur un dossier. La première note verrouille la grille.
     *
     * @param  array<int, array{passed?: bool|null, score?: float|null, comment?: string|null}>  $scores  par identifiant de critère
     */
    public function saveScores(Application $application, User $user, array $scores): void
    {
        $this->guardCanScore($application, $user);
        $posting = $application->posting;

        DB::transaction(function () use ($application, $user, $scores, $posting) {
            foreach ($posting->criteria as $criterion) {
                if (! array_key_exists($criterion->id, $scores)) {
                    continue;
                }
                $input = $scores[$criterion->id];
                ScreeningScore::query()->updateOrCreate(
                    ['application_id' => $application->id, 'screening_criterion_id' => $criterion->id, 'user_id' => $user->id],
                    [
                        'passed' => $criterion->type === CriterionType::Eliminatoire ? (bool) $input['passed'] : null,
                        'score' => $criterion->type === CriterionType::Note ? (float) $input['score'] : null,
                        'comment' => $input['comment'] ?? null,
                    ],
                );
            }
            $this->rules->lock($posting);
            if (! $posting->isGridLocked()) {
                $posting->forceFill(['grid_locked_at' => now()])->save();
                AuditLog::record('grille.verrouillage', $posting, "Grille de présélection de {$posting->reference} verrouillée (première note saisie)");
            }
        });
    }

    /**
     * Avancement par membre : qui a noté quoi.
     *
     * @return Collection<int, array{member: CommitteeMember, total: int, undeclared: int, conflicts: int, done: int, pending: int}>
     */
    public function progress(JobPosting $posting): Collection
    {
        // Pendant la présélection : les dossiers encore à examiner. Après : ceux qui ont été examinés,
        // sinon le travail du comité s'afficherait « 0 / 0 » une fois les dossiers sortis de l'examen.
        $applicationIds = $posting->status === PostingStatus::Preselection
            ? $this->evaluable($posting)->pluck('id')
            : $posting->applications()
                ->where(fn ($q) => $q->whereHas('scores')->orWhereHas('conflictDeclarations'))
                ->pluck('id');
        $criteriaCount = $posting->criteria()->count();
        $declarations = ConflictDeclaration::query()->whereIn('application_id', $applicationIds)->get()->groupBy('user_id');
        $scored = ScreeningScore::query()->whereIn('application_id', $applicationIds)
            ->selectRaw('user_id, application_id, count(*) as n')->groupBy('user_id', 'application_id')->get()->groupBy('user_id');

        return $posting->committeeMembers()->with('user')->where('role', '!=', CommitteeRole::Observateur)->get()
            ->map(function ($member) use ($applicationIds, $criteriaCount, $declarations, $scored) {
                $mine = $declarations->get($member->user_id, collect());
                $conflicts = $mine->where('has_conflict', true)->pluck('application_id');
                $done = $scored->get($member->user_id, collect())
                    ->filter(fn ($row) => $criteriaCount > 0 && $row->n >= $criteriaCount && ! $conflicts->contains($row->application_id))->count();

                return [
                    'member' => $member,
                    'total' => $applicationIds->count(),
                    'undeclared' => $applicationIds->count() - $mine->count(),
                    'conflicts' => $conflicts->count(),
                    'done' => $done,
                    'pending' => $applicationIds->count() - $conflicts->count() - $done,
                ];
            });
    }

    /**
     * Relance les membres en retard.
     *
     * @param  int|null  $minDays  ne relance que si la dernière relance (ou l'entrée au comité) date d'au moins N jours ; null = tout de suite
     * @return int nombre de membres relancés
     */
    public function remindLate(JobPosting $posting, ?int $minDays = null): int
    {
        if ($posting->status !== PostingStatus::Preselection) {
            return 0;
        }
        $sent = 0;
        foreach ($this->progress($posting) as $row) {
            $member = $row['member'];
            $reference = $member->last_reminded_at ?? $member->created_at;
            if ($row['pending'] <= 0 || ($minDays !== null && $reference->gt(now()->subDays($minDays)))) {
                continue;
            }
            Notifier::send($member->user->email, 'relance_evaluateur', [
                'prenom' => $member->user->name, 'poste' => $posting->title, 'reference' => $posting->reference,
                'restant' => $row['pending'], 'lien' => route('evaluations.posting', $posting),
            ]);
            $member->update(['last_reminded_at' => now()]);
            $sent++;
        }

        return $sent;
    }
}
