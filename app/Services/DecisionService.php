<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Application;
use App\Models\JobPosting;
use App\Models\User;
use App\Services\Scoring\PostingScoreService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Décision du comité sur les candidats classés : retenu, liste de réserve (classée), non retenu. */
class DecisionService
{
    public function __construct(private ApplicationStateMachine $machine, private PostingScoreService $scores) {}

    /**
     * @param  array<int, string>  $decisions  statut voulu par identifiant de dossier (retenu, reserve, non_retenu)
     * @return int nombre de dossiers modifiés
     */
    public function decide(JobPosting $posting, array $decisions, User $user, ?string $reason = null): int
    {
        if ($posting->status !== PostingStatus::Deliberation) {
            throw new BusinessRuleException('Les décisions se prennent à l\'étape « Délibération ».');
        }

        return DB::transaction(function () use ($posting, $decisions, $user, $reason) {
            $changed = 0;
            foreach ($posting->applications()->whereIn('id', array_keys($decisions))->get() as $application) {
                $to = ApplicationStatus::from($decisions[$application->id]);
                if (! $to->isDecision()) {
                    throw new BusinessRuleException('Décision inconnue.');
                }
                if ($application->status !== $to) {
                    $this->machine->transition($application->setRelation('posting', $posting), $to, $user, $reason);
                    $changed++;
                }
            }
            $this->rankReserve($posting);

            return $changed;
        });
    }

    /** La liste de réserve suit l'ordre du classement final : le mieux classé est appelé en premier. */
    public function rankReserve(JobPosting $posting): void
    {
        if ($posting->status !== PostingStatus::Deliberation) {
            return;
        }
        $position = 0;
        foreach ($this->scores->ranking($posting) as $row) {
            if ($row['application']->status === ApplicationStatus::Reserve) {
                Application::query()->whereKey($row['application']->id)->update(['reserve_rank' => ++$position]);
            }
        }
    }

    /** Fiche du candidat retenu pour reprise dans le SIRH. Les pièces sont jointes, encodées en base64. */
    public function hiredRecord(Application $application, bool $withFiles = true): array
    {
        $application->loadMissing(['posting.department', 'documents', 'answers.question']);
        $row = $this->scores->ranking($application->posting)->first(fn ($r) => $r['application']->id === $application->id);

        return [
            'format' => 'psi-benin-recrutement/candidat-retenu/v1',
            'exporte_le' => now()->toIso8601String(),
            'poste' => [
                'reference_avis' => $application->posting->reference, 'intitule' => $application->posting->title,
                'type_contrat' => $application->posting->contract_type->label(), 'lieu' => $application->posting->location,
                'departement' => $application->posting->department?->name,
            ],
            'candidat' => [
                'dossier' => $application->reference, 'nom' => $application->last_name, 'prenoms' => $application->first_name,
                'genre' => $application->gender?->value, 'date_naissance' => $application->birth_date?->format('Y-m-d'),
                'nationalite' => $application->nationality, 'email' => $application->email, 'telephone' => $application->phone, 'ville' => $application->city,
            ],
            'parcours' => $application->profile_snapshot ?? ['educations' => [], 'experiences' => [], 'languages' => []],
            'reponses' => $application->answers->map(fn ($a) => ['question' => $a->question?->label, 'reponse' => $a->value])->all(),
            'resultats' => ['rang' => $row['rank'] ?? null, 'note_preselection' => $row['screening'] ?? null, 'note_epreuves' => $row['tests_score'] ?? null, 'note_finale' => $row['final'] ?? null],
            'decision' => ['statut' => $application->status->label(), 'date' => $application->decided_at?->toIso8601String()],
            'pieces' => $application->documents->map(fn ($d) => [
                'type' => $d->type->label(), 'nom' => $d->original_name, 'mime' => $d->mime, 'taille_octets' => $d->size,
                'contenu_base64' => $withFiles && Storage::disk('local')->exists($d->path) ? base64_encode(Storage::disk('local')->get($d->path)) : null,
            ])->all(),
        ];
    }
}
