<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\AuditLog;
use App\Models\Candidate;
use Illuminate\Support\Facades\DB;

/** Droits du candidat sur ses données : export complet et suppression du compte. */
class CandidateDataService
{
    public function __construct(private ApplicationStateMachine $machine, private Anonymizer $anonymizer, private DocumentService $documents) {}

    /** Toutes les données que le candidat nous a confiées, dans un format lisible par machine. */
    public function export(Candidate $candidate): array
    {
        $candidate->load(['educations', 'experiences', 'languages', 'documents', 'applications.posting', 'applications.answers.question', 'applications.participations.test']);

        return [
            'exporte_le' => now()->toIso8601String(),
            'compte' => [
                ...$candidate->only(['first_name', 'last_name', 'email', 'phone', 'nationality', 'city', 'address']),
                'genre' => $candidate->gender?->label(),
                'date_naissance' => $candidate->birth_date?->format('Y-m-d'),
                'cree_le' => $candidate->created_at->toIso8601String(),
                'consentement_le' => $candidate->consent_at?->toIso8601String(),
                'version_consentement' => $candidate->consent_version,
            ],
            'diplomes' => $candidate->educations->map->only(['degree', 'field', 'institution', 'year'])->all(),
            'experiences' => $candidate->experiences->map(fn ($e) => [...$e->only(['title', 'employer', 'description']), 'debut' => $e->start_date->format('Y-m-d'), 'fin' => $e->end_date?->format('Y-m-d')])->all(),
            'langues' => $candidate->languages->map(fn ($l) => ['langue' => $l->language, 'niveau' => $l->level->label()])->all(),
            'documents' => $candidate->documents->map(fn ($d) => ['nom' => $d->original_name, 'type' => $d->type->label(), 'taille_octets' => $d->size, 'ajoute_le' => $d->created_at->toIso8601String()])->all(),
            'candidatures' => $candidate->applications->map(fn ($a) => [
                'dossier' => $a->reference,
                'avis' => $a->posting->title,
                'reference_avis' => $a->posting->reference,
                'deposee_le' => $a->created_at->toIso8601String(),
                'statut' => $a->publicStatus()->label(),
                'motivation' => $a->motivation,
                'reponses' => $a->answers->map(fn ($r) => ['question' => $r->question?->label, 'reponse' => $r->value])->all(),
                'convocations' => $a->participations->filter(fn ($p) => $p->convoked_at)->map(fn ($p) => ['epreuve' => $p->test->title, 'date' => $p->test->scheduled_at?->toIso8601String()])->values()->all(),
            ])->all(),
        ];
    }

    /**
     * Suppression du compte : désistement des candidatures en cours, anonymisation
     * immédiate des dossiers (sauf dossier retenu, conservé pour l'embauche), effacement du profil et des pièces.
     */
    public function deleteAccount(Candidate $candidate): void
    {
        DB::transaction(function () use ($candidate) {
            foreach ($candidate->applications()->with(['posting', 'documents'])->get() as $application) {
                if ($application->status === ApplicationStatus::Retenu) {
                    $application->update(['candidate_id' => null]);

                    continue;
                }
                if ($this->machine->can($application, ApplicationStatus::Desiste)) {
                    $this->machine->transition($application, ApplicationStatus::Desiste, null, 'Suppression du compte candidat', 'Candidat');
                }
                $this->anonymizer->anonymize($application, 'Suppression du compte à la demande du candidat');
            }
            foreach ($candidate->documents()->get() as $document) {
                $this->documents->removeFromProfile($document);
            }
            AuditLog::record('candidat.suppression', null, "Compte candidat n° {$candidate->id} supprimé à sa demande");
            $candidate->delete();
        });
    }
}
