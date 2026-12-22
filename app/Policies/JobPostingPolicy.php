<?php

namespace App\Policies;

use App\Models\JobPosting;
use App\Models\User;

class JobPostingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHr();
    }

    /** Vue complète de l'avis, notes comprises. Un RH évaluateur n'y accède qu'une fois l'avis clos. */
    public function view(User $user, JobPosting $posting): bool
    {
        return $user->isHr() && ($posting->isFrozen() || $user->handles($posting));
    }

    public function create(User $user): bool
    {
        return $user->isHr();
    }

    /** Toute action RH qui modifie l'avis ou ses dossiers. Impossible une fois l'avis terminé ou annulé. */
    public function manage(User $user, JobPosting $posting): bool
    {
        return $user->handles($posting) && ! $posting->isFrozen();
    }

    /** Accès à l'espace comité de cet avis : uniquement si l'on y siège. */
    public function committee(User $user, JobPosting $posting): bool
    {
        return $user->sitsOn($posting);
    }

    /** Droit de noter : président ou membre (pas observateur), avis non figé. */
    public function evaluate(User $user, JobPosting $posting): bool
    {
        $membership = $user->membershipFor($posting);

        return $membership !== null && $membership->canScore() && ! $posting->isFrozen();
    }
}
