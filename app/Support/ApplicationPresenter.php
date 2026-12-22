<?php

namespace App\Support;

use App\Enums\ApplicationStatus;
use App\Models\Application;

class ApplicationPresenter
{
    /** Ce que le candidat a le droit de voir de son dossier : statut public et convocations, rien d'autre. */
    public static function forCandidate(Application $a): array
    {
        $public = $a->publicStatus();

        return [
            'id' => $a->id,
            'reference' => $a->reference,
            'posting' => ['title' => $a->posting->title, 'reference' => $a->posting->reference, 'slug' => $a->posting->slug],
            'submitted_at' => $a->created_at->translatedFormat('j F Y'),
            'status' => $public->value,
            'status_label' => $a->status === ApplicationStatus::Desiste ? 'Clos (désistement)' : $public->label(),
            'can_withdraw' => ! $a->posting->isFrozen() && $a->status->canTransitionTo(ApplicationStatus::Desiste),
            'convocations' => $a->status === ApplicationStatus::Desiste ? [] : $a->participations
                ->filter(fn ($p) => $p->convoked_at !== null)
                ->sortBy(fn ($p) => $p->test->scheduled_at)
                ->map(fn ($p) => [
                    'title' => $p->test->title,
                    'type' => $p->test->type->label(),
                    'date' => $p->test->scheduled_at?->translatedFormat('l j F Y à H\hi'),
                    'location' => $p->test->location,
                    'visio_link' => $p->test->visio_link,
                    'qcm_url' => $p->qcm_token ? url("/qcm/{$p->qcm_token}") : null,
                ])->values()->all(),
        ];
    }
}
