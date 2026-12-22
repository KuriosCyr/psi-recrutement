<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\CommitteeRole;
use App\Enums\CriterionType;
use App\Enums\PostingStatus;
use App\Enums\PostingType;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\JobPosting;
use App\Models\RecruitmentRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cycle de vie d'un avis : création, référence, changements d'étape et leurs effets. */
class PostingWorkflow
{
    public function __construct(private ApplicationStateMachine $machine, private QcmService $qcm) {}

    /** Référence lisible et unique : PSI-BJ-2026-007. */
    public function nextReference(): string
    {
        $year = now()->year;
        $n = JobPosting::query()->where('reference', 'like', "PSI-BJ-{$year}-%")->count();
        do {
            $reference = sprintf('PSI-BJ-%d-%03d', $year, ++$n);
        } while (JobPosting::query()->where('reference', $reference)->exists());

        return $reference;
    }

    public function create(array $data, User $author, ?RecruitmentRequest $request = null): JobPosting
    {
        $reference = $this->nextReference();

        return JobPosting::query()->create([
            ...$data,
            'reference' => $reference,
            'slug' => Str::slug($data['title']).'-'.Str::lower($reference),
            'status' => PostingStatus::Brouillon,
            'created_by' => $author->id,
            'recruitment_request_id' => $request?->id,
        ]);
    }

    /** Transforme une demande validée en avis (brouillon) en reprenant ses informations. */
    public function createFromRequest(RecruitmentRequest $request, User $author): JobPosting
    {
        $posting = $this->create([
            'title' => $request->title,
            'type' => match ($request->contract_type->value) {
                'consultance' => PostingType::Consultance,
                'stage' => PostingType::Stage,
                default => PostingType::Offre,
            },
            'contract_type' => $request->contract_type,
            'department_id' => $request->department_id,
            'location' => $request->location ?: 'Cotonou',
            'positions_count' => $request->positions_count,
            'description' => "À compléter à partir des termes de référence.\n\nContexte : {$request->justification}",
        ], $author, $request);

        AuditLog::record('avis.creation', $posting, "Avis {$posting->reference} créé à partir de la demande n° {$request->id}");

        return $posting;
    }

    public function transition(JobPosting $posting, PostingStatus $to, User $actor, bool $viaReport = false): JobPosting
    {
        $from = $posting->status;

        if (! $from->canTransitionTo($to)) {
            throw new BusinessRuleException("Passage de l'étape « {$from->label()} » à « {$to->label()} » non autorisé.");
        }
        if ($to === PostingStatus::Termine && ! $viaReport) {
            throw new BusinessRuleException('Un avis ne se termine que par la validation du rapport final par le DRH.');
        }
        if ($to === PostingStatus::Publie && ($posting->closes_at === null || $posting->closes_at->isPast())) {
            throw new BusinessRuleException('Indiquez une date de clôture à venir avant de publier l\'avis.');
        }
        $withoutRequest = $to === PostingStatus::Publie && $this->lacksApprovedRequest($posting);
        if ($withoutRequest && ! $actor->isDrh()) {
            throw new BusinessRuleException('Cet avis ne vient pas d\'une demande de recrutement validée : seul le DRH peut le publier.');
        }
        if ($to === PostingStatus::Preselection) {
            $this->guardScreeningReady($posting);
        }
        if ($from === PostingStatus::Epreuves && $to === PostingStatus::Deliberation) {
            $this->qcm->finalizeExpired();
            if ($n = $this->qcm->running($posting)) {
                throw new BusinessRuleException("{$n} candidat(s) passent encore un test en ligne. Attendez la fin du temps imparti avant d'ouvrir la délibération.");
            }
        }

        return DB::transaction(function () use ($posting, $from, $to, $actor, $withoutRequest) {
            $posting->status = $to;
            match ($to) {
                PostingStatus::Publie => $posting->published_at ??= now(),
                PostingStatus::Cloture => $posting->closed_at = now(),
                PostingStatus::Termine, PostingStatus::Annule => $posting->ended_at = now(),
                default => null,
            };
            $posting->save();

            if ($to === PostingStatus::Preselection) {
                // Tous les dossiers reçus entrent en examen.
                $posting->applications()->where('status', ApplicationStatus::Recue)->get()
                    ->each(fn ($a) => $this->machine->transition($a->setRelation('posting', $posting), ApplicationStatus::EnExamen, $actor, 'Ouverture de la présélection'));
            }

            if ($withoutRequest) {
                AuditLog::record('avis.sans_demande', $posting, "Publication de {$posting->reference} autorisée par {$actor->name} (DRH) sans demande de recrutement validée");
            }
            AuditLog::record('avis.etape', $posting, "Avis {$posting->reference} : {$from->label()} → {$to->label()}");

            return $posting;
        });
    }

    /** Premier passage en publication d'un avis qui ne vient pas d'une demande validée. */
    public function lacksApprovedRequest(JobPosting $posting): bool
    {
        return $posting->published_at === null && $posting->request?->status !== RequestStatus::Validee;
    }

    /** La présélection exige une grille et au moins un évaluateur. */
    private function guardScreeningReady(JobPosting $posting): void
    {
        if ($posting->criteria()->where('type', CriterionType::Note)->doesntExist() && $posting->criteria()->doesntExist()) {
            throw new BusinessRuleException('Définissez la grille de présélection avant d\'ouvrir la présélection.');
        }
        if ($posting->committeeMembers()->where('role', '!=', CommitteeRole::Observateur)->doesntExist()) {
            throw new BusinessRuleException('Désignez au moins un membre du comité (hors observateurs) avant d\'ouvrir la présélection.');
        }
    }

    /** Clôture automatique des avis dont la date limite est passée. Retourne le nombre d'avis clos. */
    public function closeExpired(): int
    {
        $expired = JobPosting::query()->where('status', PostingStatus::Publie)
            ->whereNotNull('closes_at')->where('closes_at', '<', now())->get();

        foreach ($expired as $posting) {
            $posting->update(['status' => PostingStatus::Cloture, 'closed_at' => now()]);
            AuditLog::record('avis.cloture_auto', $posting, "Avis {$posting->reference} clos automatiquement à l'échéance");
        }

        return $expired->count();
    }
}
