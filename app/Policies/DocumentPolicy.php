<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    /** Un fichier candidat n'est lisible que par RH/DRH ou par un membre du comité d'un avis auquel il est rattaché. */
    public function view(User $user, Document $document): bool
    {
        if ($user->isHr()) {
            return true;
        }
        $postingIds = $user->committeeMemberships->pluck('job_posting_id');

        return $postingIds->isNotEmpty()
            && $document->applications()->whereIn('job_posting_id', $postingIds)->exists();
    }
}
