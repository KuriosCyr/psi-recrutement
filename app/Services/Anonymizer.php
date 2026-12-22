<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Anonymisation d'un dossier : les données d'identité et les pièces sont effacées,
 * les notes et le genre sont conservés pour les statistiques et l'intégrité du PV.
 */
class Anonymizer
{
    public function __construct(private DocumentService $documents) {}

    public function anonymize(Application $application, string $reason = 'Durée de conservation dépassée'): void
    {
        if ($application->anonymized_at !== null) {
            return;
        }

        DB::transaction(function () use ($application, $reason) {
            foreach ($application->documents as $document) {
                $application->documents()->detach($document->id);
                // Le fichier reste si le candidat le garde dans son profil ou s'il sert à un autre dossier.
                if ($document->candidate_id === null && ! $document->applications()->exists()) {
                    $this->documents->destroy($document);
                }
            }
            $application->answers()->update(['value' => null, 'document_id' => null]);
            $application->conflictDeclarations()->update(['comment' => null]);

            $application->forceFill([
                'candidate_id' => null,
                'active_key' => null,
                'first_name' => 'Anonyme',
                'last_name' => 'n° '.$application->id,
                'email' => null,
                'phone' => null,
                'birth_date' => null,
                'city' => null,
                'nationality' => null,
                'motivation' => null,
                'profile_snapshot' => null,
                'source_note' => null,
                'anonymized_at' => now(),
            ])->save();

            AuditLog::record('dossier.anonymisation', $application, "Dossier {$application->reference} anonymisé : {$reason}");
        });
    }

    /**
     * Tâche planifiée : anonymise les dossiers non retenus (écartés, non retenus, désistés,
     * réserve non appelée) des avis finis depuis plus de N mois. Le délai part de la fin de l'avis :
     * une écriture technique sur le dossier ne le repousse pas. Personne n'est recruté sur un avis annulé,
     * donc un dossier « retenu » y suit la même règle.
     */
    public function anonymizeExpired(): int
    {
        $months = (int) Setting::get('duree_conservation_mois');
        $count = 0;

        Application::query()->whereNull('anonymized_at')
            ->whereHas('posting', fn ($q) => $q->whereIn('status', [PostingStatus::Termine, PostingStatus::Annule])->where('ended_at', '<', now()->subMonths($months)))
            ->where(fn ($q) => $q->where('status', '!=', ApplicationStatus::Retenu)
                ->orWhereHas('posting', fn ($p) => $p->where('status', PostingStatus::Annule)))
            ->with('documents')
            ->chunkById(100, function ($applications) use (&$count, $months) {
                foreach ($applications as $application) {
                    $this->anonymize($application, "Conservation de {$months} mois dépassée");
                    $count++;
                }
            });

        return $count;
    }
}
