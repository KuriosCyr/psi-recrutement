<?php

namespace App\Support;

use App\Enums\ApplicationStatus;
use App\Enums\PublicStatus;
use App\Models\Application;

class ApplicationPresenter
{
    /** Ce que le candidat a le droit de voir de son dossier : statut public et convocations, rien d'autre. */
    public static function forCandidate(Application $a): array
    {
        $public = $a->publicStatus();
        $withdrawn = $a->status === ApplicationStatus::Desiste || $a->withdrawn_at !== null;

        return [
            'id' => $a->id,
            'reference' => $a->reference,
            'posting' => ['title' => $a->posting->title, 'reference' => $a->posting->reference, 'slug' => $a->posting->slug],
            'submitted_at' => $a->created_at->translatedFormat('j F Y'),
            'status' => $public->value,
            'status_label' => $withdrawn ? 'Clos (désistement)' : $public->label(),
            'can_withdraw' => $public !== PublicStatus::Clos,
            'convocations' => $withdrawn ? [] : $a->participations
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

    /** Ligne de la liste RH des dossiers. */
    public static function row(Application $a): array
    {
        return [
            'id' => $a->id,
            'reference' => $a->reference,
            'full_name' => $a->full_name,
            'email' => $a->email,
            'phone' => $a->phone,
            'gender' => $a->gender?->value,
            'city' => $a->city,
            'source' => $a->source->label(),
            'status' => $a->status->value,
            'status_label' => $a->status->label().($a->withdrawn_at !== null && $a->status !== ApplicationStatus::Desiste ? ' (s\'est désisté depuis)' : ''),
            'reserve_rank' => $a->reserve_rank,
            'submitted_at' => $a->created_at->format('d/m/Y H:i'),
            'anonymized' => $a->anonymized_at !== null,
        ];
    }

    /** Contenu du dossier pour le RH et le comité : identité, parcours, réponses, pièces. Aucune note. */
    public static function dossier(Application $a): array
    {
        $a->loadMissing(['answers.question', 'documents']);

        return [
            ...self::row($a),
            'gender_label' => $a->gender?->label(),
            'birth_date' => $a->birth_date?->format('d/m/Y'),
            'nationality' => $a->nationality,
            'motivation' => $a->motivation,
            'source_note' => $a->source_note,
            'has_account' => $a->candidate_id !== null,
            'snapshot' => $a->profile_snapshot,
            'answers' => $a->answers->map(fn ($r) => ['question' => $r->question?->label, 'value' => $r->value, 'document_id' => $r->document_id])->all(),
            'documents' => $a->documents->map(fn ($d) => [
                'id' => $d->id, 'name' => $d->original_name, 'type_label' => $d->type->label(), 'mime' => $d->mime,
                'previewable' => $d->isPreviewable(), 'url' => route('documents.show', $d),
            ])->all(),
        ];
    }
}
