<?php

namespace App\Services;

use App\Models\JobAlert;
use App\Models\JobPosting;

/** Alertes e-mail : envoi des nouveaux avis aux abonnés confirmés de la catégorie. */
class JobAlertService
{
    /** @return int nombre d'e-mails mis en file d'attente */
    public function notifyNewPostings(): int
    {
        $sent = 0;
        $postings = JobPosting::query()->open()->whereNull('alerts_sent_at')->with('department')->get();

        foreach ($postings as $posting) {
            $alerts = JobAlert::query()->whereNotNull('confirmed_at')
                ->where(fn ($q) => $q->whereNull('posting_type')->orWhere('posting_type', $posting->type))
                ->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', $posting->department_id))
                ->get()->unique('email');

            foreach ($alerts as $alert) {
                $sent += (int) Notifier::send($alert->email, 'nouvel_avis', [
                    'poste' => $posting->title,
                    'type' => $posting->type->label(),
                    'lieu' => $posting->location,
                    'date_limite' => $posting->closes_at?->translatedFormat('j F Y') ?? 'non précisée',
                    'lien' => route('carrieres.show', $posting->slug),
                    'lien_desabonnement' => route('alertes.desabonner', $alert->token),
                ]);
            }
            $posting->forceFill(['alerts_sent_at' => now()])->save();
        }

        return $sent;
    }
}
