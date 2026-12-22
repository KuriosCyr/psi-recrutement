<?php

namespace App\Services;

use App\Models\Application;
use App\Models\JobPosting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Doublons au sein d'un avis : même adresse e-mail ou même téléphone (numéro normalisé). */
class DuplicateDetector
{
    /** @return array{emails: Collection<int, string>, phones: Collection<int, string>} valeurs présentes plus d'une fois */
    public function repeatedValues(JobPosting $posting): array
    {
        $repeated = fn (string $column) => $posting->applications()->whereNotNull($column)->whereNull('anonymized_at')
            ->groupBy($column)->havingRaw('count(*) > 1')->pluck($column);

        return ['emails' => $repeated('email'), 'phones' => $repeated('phone_normalized')];
    }

    public function scopeDuplicates(Builder $query, JobPosting $posting): Builder
    {
        $values = $this->repeatedValues($posting);

        return $query->where(fn ($q) => $q->whereIn('email', $values['emails'])->orWhereIn('phone_normalized', $values['phones']));
    }

    /** @return Collection<int, Application> autres dossiers du même avis partageant l'e-mail ou le téléphone */
    public function duplicatesOf(Application $application): Collection
    {
        if ($application->anonymized_at !== null || ($application->email === null && $application->phone_normalized === null)) {
            return collect();
        }

        return Application::query()->where('job_posting_id', $application->job_posting_id)
            ->whereKeyNot($application->id)->whereNull('anonymized_at')
            ->where(fn ($q) => $q
                ->when($application->email, fn ($w, $email) => $w->orWhere('email', $email))
                ->when($application->phone_normalized, fn ($w, $phone) => $w->orWhere('phone_normalized', $phone)))
            ->get();
    }
}
