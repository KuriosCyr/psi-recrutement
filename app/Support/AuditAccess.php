<?php

namespace App\Support;

use App\Enums\CommitteeRole;
use App\Enums\PostingStatus;
use App\Models\Application;
use App\Models\ConflictDeclaration;
use App\Models\FinalReport;
use App\Models\JobPosting;
use App\Models\Test;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Qui lit le détail d'une ligne du journal d'audit.
 * L'administrateur technique voit que l'action a eu lieu, pas son contenu dès qu'elle touche un recrutement.
 * Le DRH voit tout, sauf les avis en cours dont il évalue les candidats ou pour lesquels il a un conflit d'intérêts.
 */
class AuditAccess
{
    /** Actions sans lien avec un recrutement. Toute autre action, même ajoutée plus tard, est masquée à l'administrateur. */
    private const TECHNICAL = ['utilisateur.', 'gabarit.', 'parametres.', 'connexion.'];

    /** Restreint une requête sur le journal aux lignes dont l'utilisateur peut lire le détail. */
    public static function readable(Builder $query, User $user): Builder
    {
        if (! $user->isDrh()) {
            return $query->where(function (Builder $w) use ($user) {
                $w->whereRaw('1 = 0');
                foreach ($user->isAdmin() ? self::TECHNICAL : [] as $prefix) {
                    $w->orWhere('action', 'like', $prefix.'%');
                }
            });
        }

        $postings = self::closedTo($user);
        $subjects = [
            'JobPosting' => $postings,
            'Application' => Application::query()->whereIn('job_posting_id', $postings)->select('id'),
            'Test' => Test::query()->whereIn('job_posting_id', $postings)->select('id'),
            'FinalReport' => FinalReport::query()->whereIn('job_posting_id', $postings)->select('id'),
        ];

        return $query->where(function (Builder $w) use ($subjects) {
            $w->whereNull('subject_type')->orWhereNotIn('subject_type', array_keys($subjects));
            foreach ($subjects as $type => $ids) {
                $w->orWhere(fn (Builder $s) => $s->where('subject_type', $type)->whereNotIn('subject_id', $ids));
            }
        });
    }

    /** @return array<int, int> avis en cours dont le détail est fermé à ce DRH (même règle que User::handles) */
    private static function closedTo(User $user): array
    {
        return JobPosting::query()->whereNotIn('status', [PostingStatus::Termine, PostingStatus::Annule])
            ->where(fn ($q) => $q
                ->whereHas('committeeMembers', fn ($m) => $m->where('user_id', $user->id)->where('role', '!=', CommitteeRole::Observateur))
                ->orWhereIn('id', ConflictDeclaration::query()->where('user_id', $user->id)->where('has_conflict', true)->select('job_posting_id')))
            ->pluck('id')->all();
    }
}
