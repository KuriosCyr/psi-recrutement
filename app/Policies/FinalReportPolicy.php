<?php

namespace App\Policies;

use App\Models\FinalReport;
use App\Models\User;

class FinalReportPolicy
{
    public function view(User $user, FinalReport $report): bool
    {
        return $user->isHr();
    }

    /** Seul le DRH valide, et seulement la dernière version, une seule fois. */
    public function validate(User $user, FinalReport $report): bool
    {
        return $user->isDrh()
            && $report->validated_at === null
            && ! $report->posting->isFrozen()
            && $report->version === (int) $report->posting->reports()->max('version');
    }
}
