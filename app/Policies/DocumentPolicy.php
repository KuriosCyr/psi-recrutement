<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\ConflictDeclaration;
use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    /**
     * Un fichier candidat n'est lisible que par le RH/DRH qui gère l'avis, ou par un membre du comité
     * tant que l'avis est en cours et après avoir déclaré n'avoir aucun conflit d'intérêts avec ce candidat.
     */
    public function view(User $user, Document $document): bool
    {
        $applications = $document->applications()->with('posting')->get();

        if ($user->isHr() && ($applications->isEmpty() || $applications->contains(fn (Application $a) => $user->can('view', $a->posting)))) {
            return true;
        }
        $declarations = ConflictDeclaration::query()->where('user_id', $user->id)->whereIn('application_id', $applications->modelKeys())->get()->keyBy('application_id');

        // Le conflit porte sur la personne : la même pièce jointe à un autre avis reste fermée.
        if ($declarations->contains('has_conflict', true)) {
            return false;
        }

        return $applications->contains(function (Application $application) use ($user, $declarations) {
            $membership = $user->membershipFor($application->posting);

            // L'observateur ne note pas : il consulte sans déclaration.
            return $membership !== null && ! $application->posting->isFrozen()
                && (! $membership->canScore() || $declarations->has($application->id));
        });
    }
}
