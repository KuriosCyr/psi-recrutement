<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    /** RH/DRH, ou membre du comité de l'avis concerné. */
    public function view(User $user, Application $application): bool
    {
        return $user->can('view', $application->posting) || $user->sitsOn($application->posting);
    }

    public function manage(User $user, Application $application): bool
    {
        return $user->can('manage', $application->posting);
    }
}
