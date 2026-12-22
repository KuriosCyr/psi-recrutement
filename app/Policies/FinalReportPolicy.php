<?php

namespace App\Policies;

use App\Models\FinalReport;
use App\Models\User;

class FinalReportPolicy
{
    public function view(User $user, FinalReport $report): bool
    {
        return $user->can('view', $report->posting);
    }

    /** Seul le DRH valide, et seulement la dernière version, une seule fois. */
    public function validate(User $user, FinalReport $report): bool
    {
        return $user->isDrh()
            && $report->validated_at === null
            && $user->can('manage', $report->posting)
            && $report->version === (int) $report->posting->reports()->max('version');
    }
}
