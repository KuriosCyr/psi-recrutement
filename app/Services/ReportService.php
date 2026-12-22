<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Application;
use App\Models\ApplicationStatusLog;
use App\Models\AuditLog;
use App\Models\ConflictDeclaration;
use App\Models\FinalReport;
use App\Models\JobPosting;
use App\Models\TestParticipation;
use App\Models\User;
use App\Services\Scoring\PostingScoreService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Rapport final (PV de recrutement) : généré depuis les données, versionné, figé, validé par le DRH. */
class ReportService
{
    /** Modèle d'e-mail envoyé selon la décision. */
    private const REPLIES = [
        ApplicationStatus::Retenu->value => 'decision_retenu',
        ApplicationStatus::Reserve->value => 'decision_reserve',
        ApplicationStatus::NonRetenu->value => 'decision_regret',
        ApplicationStatus::Ecarte->value => 'decision_regret',
    ];

    public function __construct(private PostingScoreService $scores, private PostingWorkflow $workflow) {}

    /** Chaque génération crée une nouvelle version et fige le classement dans un instantané. */
    public function generate(JobPosting $posting, string $recommendation, User $user): FinalReport
    {
        if ($posting->status !== PostingStatus::Deliberation) {
            throw new BusinessRuleException('Le rapport final se génère à l\'étape « Délibération ».');
        }

        return DB::transaction(function () use ($posting, $recommendation, $user) {
            $version = (int) $posting->reports()->max('version') + 1;
            $snapshot = $this->snapshot($posting, $recommendation, $user, $version);
            $path = "rapports/{$posting->id}/pv-{$posting->reference}-v{$version}.pdf";
            Storage::disk('local')->put($path, Pdf::loadView('pdf.rapport', ['r' => $snapshot])->output());

            $report = $posting->reports()->create([
                'version' => $version, 'recommendation' => $recommendation, 'snapshot' => $snapshot, 'pdf_path' => $path, 'generated_by' => $user->id,
            ]);
            AuditLog::record('rapport.generation', $report, "Rapport final de {$posting->reference} généré (version {$version})");

            return $report;
        });
    }

    /** Validation par le DRH : clôture l'avis. Retourne le nombre de réponses envoyées aux candidats. */
    public function validate(FinalReport $report, User $drh, bool $notifyCandidates = false): int
    {
        $posting = $report->posting;
        $undecided = $posting->applications()->whereIn('status', [ApplicationStatus::Recue, ApplicationStatus::EnExamen, ApplicationStatus::Preselectionne, ApplicationStatus::Convoque])->count();
        if ($undecided > 0) {
            throw new BusinessRuleException("{$undecided} dossier(s) n'ont pas encore de décision. Décidez de tous les dossiers avant de valider le rapport.");
        }
        $lastChange = ApplicationStatusLog::query()->whereIn('application_id', $posting->applications()->select('id'))->max('created_at');
        if ($lastChange !== null && $report->created_at->lt($lastChange)) {
            throw new BusinessRuleException('Des décisions ont changé depuis la génération de ce rapport. Générez une nouvelle version avant de valider.');
        }

        if ($this->fingerprint($report->snapshot) !== $this->fingerprint($this->snapshot($posting, $report->recommendation, $drh, $report->version))) {
            throw new BusinessRuleException('Les notes, les règles de calcul ou le comité ont changé depuis la génération de ce rapport. Générez une nouvelle version avant de valider.');
        }

        return DB::transaction(function () use ($report, $drh, $posting, $notifyCandidates) {
            $report->update(['validated_by' => $drh->id, 'validated_at' => now()]);
            $this->workflow->transition($posting, PostingStatus::Termine, $drh, viaReport: true);
            AuditLog::record('rapport.validation', $report, "Rapport final de {$posting->reference} (version {$report->version}) validé par le DRH : avis clôturé");

            return $notifyCandidates ? $this->notifyDecisions($posting) : 0;
        });
    }

    /**
     * Candidats qui attendent encore une réponse : ceux qui ont une décision ou, si l'avis est annulé, tous.
     */
    public function awaitingReply(JobPosting $posting): HasMany
    {
        return $posting->applications()
            ->when($posting->status !== PostingStatus::Annule, fn ($q) => $q->whereIn('status', array_keys(self::REPLIES)))
            ->whereNull('decision_notified_at')->whereNull('withdrawn_at')->whereNull('anonymized_at')->where('status', '!=', ApplicationStatus::Desiste);
    }

    /**
     * Réponses aux candidats après décision (retenu, liste de réserve, regret) ou après annulation de l'avis.
     * Chaque candidat n'est notifié qu'une fois. Retourne le nombre d'e-mails mis en file.
     */
    public function notifyDecisions(JobPosting $posting): int
    {
        if (! $posting->isFrozen()) {
            throw new BusinessRuleException('Les réponses aux candidats s\'envoient après la validation du rapport final par le DRH, ou après l\'annulation de l\'avis.');
        }
        $cancelled = $posting->status === PostingStatus::Annule;
        $sent = 0;
        foreach ($this->awaitingReply($posting)->get() as $application) {
            $ok = Notifier::send($application->email, $cancelled ? 'avis_annule' : self::REPLIES[$application->status->value], [
                'prenom' => $application->first_name, 'nom' => $application->last_name, 'poste' => $posting->title, 'reference' => $posting->reference,
            ]);
            // Sans adresse e-mail (dossier papier), le RH prévient le candidat autrement ; le dossier reste « à notifier ».
            if ($ok) {
                $application->forceFill(['decision_notified_at' => now()])->save();
                $sent++;
            }
        }
        AuditLog::record('decision.notification', $posting, "{$sent} réponse(s) envoyée(s) aux candidats de {$posting->reference}");

        return $sent;
    }

    /** Données figées du rapport : tout ce que le PDF affiche vient de cet instantané. */
    public function snapshot(JobPosting $posting, string $recommendation, User $user, int $version): array
    {
        $posting->load(['department', 'request.user', 'request.decider', 'committeeMembers.user', 'criteria', 'tests']);
        $applications = $posting->applications()->get();
        $ranking = $this->scores->ranking($posting);
        $convokedIds = TestParticipation::query()->whereIn('test_id', $posting->tests->pluck('id'))->whereNotNull('convoked_at')->distinct()->pluck('application_id');
        $inRace = $applications->whereIn('status', ApplicationStatus::inRace());

        return [
            'version' => $version,
            'generated_at' => now()->format('d/m/Y H:i'),
            'generated_by' => $user->name,
            'posting' => [
                'reference' => $posting->reference, 'title' => $posting->title, 'type' => $posting->type->label(), 'contract' => $posting->contract_type->label(),
                'location' => $posting->location, 'department' => $posting->department?->name, 'positions_count' => $posting->positions_count,
            ],
            'committee' => $posting->committeeMembers->sortBy(fn ($m) => array_search($m->role->value, ['president', 'membre', 'observateur']))
                ->map(fn ($m) => ['name' => $m->user->name, 'job_title' => $m->user->job_title, 'role' => $m->role->label()])->values()->all(),
            'conflicts' => $this->conflicts($posting),
            'late_hr_evaluators' => $this->lateHrEvaluators($posting),
            'chronology' => $this->chronology($posting),
            'stats' => [
                'received' => $applications->count(),
                'by_source' => $applications->groupBy(fn ($a) => $a->source->label())->map->count()->all(),
                'screened_out' => $applications->where('status', ApplicationStatus::Ecarte)->count(),
                'withdrawn' => $applications->where('status', ApplicationStatus::Desiste)->count(),
                'shortlisted' => $inRace->count(),
                'convoked' => $convokedIds->count(),
                'retained' => $applications->where('status', ApplicationStatus::Retenu)->count(),
                'reserve' => $applications->where('status', ApplicationStatus::Reserve)->count(),
                'gender' => [
                    'Dossiers reçus' => $this->genderSplit($applications),
                    'Présélectionnés' => $this->genderSplit($inRace),
                    'Convoqués' => $this->genderSplit($applications->whereIn('id', $convokedIds)),
                    'Retenus' => $this->genderSplit($applications->where('status', ApplicationStatus::Retenu)),
                ],
            ],
            'method' => [
                'settings' => $posting->scoringSettings(),
                'criteria' => $posting->criteria->map(fn ($c) => [
                    'label' => $c->label, 'type' => $c->type->label(), 'max_score' => $c->max_score,
                    'weight' => $c->type->value === 'note' ? $c->weight : null, 'guidance' => $c->guidance,
                ])->all(),
                'tests' => $posting->tests->map(fn ($t) => [
                    'id' => $t->id, 'title' => $t->title, 'type' => $t->type->label(), 'date' => $t->scheduled_at?->format('d/m/Y'),
                    'max_score' => $t->max_score, 'weight' => $t->weight, 'threshold' => $t->eliminatory_threshold,
                ])->all(),
            ],
            'ranking' => $ranking->map(fn (array $row) => [
                'rank' => $row['rank'],
                'name' => $row['application']->full_name,
                'reference' => $row['application']->reference,
                'gender' => $row['application']->gender?->value,
                'screening' => $row['screening'],
                'tests' => collect($row['tests'])->map(fn ($t) => $t['absent'] ? 'Absent' : $t['score'])->all(),
                'tests_score' => $row['tests_score'],
                'final' => $row['final'],
                'classable' => $row['classable'],
                'reasons' => $row['reasons'],
                'missing' => $row['missing'],
                'status' => $row['application']->status->value,
                'status_label' => $row['application']->status->label(),
                'reserve_rank' => $row['application']->reserve_rank,
            ])->all(),
            'recommendation' => $recommendation,
        ];
    }

    /** Contenu du rapport qui fonde la décision, sous une forme comparable (l'ordre des clés et 20 / 20.0 ne comptent pas). */
    private function fingerprint(array $snapshot): string
    {
        $normalize = function (mixed $value) use (&$normalize): mixed {
            if (! is_array($value)) {
                return is_int($value) || is_float($value) ? number_format($value, 4, '.', '') : $value;
            }
            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map($normalize, $value);
        };

        return json_encode($normalize(array_intersect_key($snapshot, array_flip(['committee', 'conflicts', 'late_hr_evaluators', 'stats', 'method', 'ranking']))), JSON_THROW_ON_ERROR);
    }

    /** Conflits d'intérêts déclarés, en cours ou levés. Le commentaire du membre, parfois personnel, n'est pas repris. */
    private function conflicts(JobPosting $posting): array
    {
        $current = ConflictDeclaration::query()->where('job_posting_id', $posting->id)->where('has_conflict', true)
            ->with(['user:id,name', 'application'])->orderBy('id')->get()->map(fn ($d) => [
                'member' => $d->user->name, 'candidate' => $d->application->full_name, 'reference' => $d->application->reference,
                'outcome' => 'N\'a pas évalué ce candidat',
            ]);
        $applications = $posting->applications()->get()->keyBy('id');
        $lifted = AuditLog::query()->where('action', 'conflit.levee')->where('subject_type', 'Application')
            ->whereIn('subject_id', $applications->keys())->orderBy('id')->get()->map(fn ($log) => [
                'member' => $log->properties['membre'] ?? '—', 'candidate' => $applications[$log->subject_id]->full_name, 'reference' => $applications[$log->subject_id]->reference,
                'outcome' => "Conflit levé le {$log->created_at->format('d/m/Y')} par {$log->actor}. Motif : ".($log->properties['motif'] ?? '—'),
            ]);

        return $current->concat($lifted)->values()->all();
    }

    /** RH ou DRH entrés au jury après la première note : ils ont pu voir les notes des autres avant de donner les leurs. */
    private function lateHrEvaluators(JobPosting $posting): array
    {
        return $posting->committeeMembers
            ->filter(fn ($m) => $m->canScore() && $m->user->isHr() && $posting->grid_locked_at !== null && $m->created_at->gt($posting->grid_locked_at))
            ->map(fn ($m) => $m->user->name)->values()->all();
    }

    private function chronology(JobPosting $posting): array
    {
        $events = collect();
        if ($posting->request) {
            $events->push(['date' => $posting->request->submitted_at, 'label' => "Demande de recrutement soumise par {$posting->request->user?->name}"]);
            $events->push(['date' => $posting->request->decided_at, 'label' => "Demande validée par {$posting->request->decider?->name}"]);
        }
        if ($waiver = AuditLog::query()->where('action', 'avis.sans_demande')->where('subject_type', 'JobPosting')->where('subject_id', $posting->id)->first()) {
            $events->push(['date' => $waiver->created_at, 'label' => "Publication autorisée par {$waiver->actor} (DRH), sans demande de recrutement préalable"]);
        }
        $events->push(['date' => $posting->published_at, 'label' => 'Publication de l\'avis']);
        $events->push(['date' => $posting->closed_at ?? $posting->closes_at, 'label' => 'Clôture de la réception des candidatures']);

        $stages = ['Présélection' => 'Ouverture de la présélection', 'Épreuves' => 'Passage aux épreuves', 'Délibération' => 'Ouverture de la délibération'];
        foreach (AuditLog::query()->where('action', 'avis.etape')->where('subject_type', 'JobPosting')->where('subject_id', $posting->id)->orderBy('id')->get() as $log) {
            foreach ($stages as $stage => $label) {
                if (str_ends_with($log->description, "→ {$stage}")) {
                    $events->push(['date' => $log->created_at, 'label' => $label]);
                }
            }
        }
        foreach ($posting->tests as $test) {
            $events->push(['date' => $test->scheduled_at, 'label' => "Épreuve : {$test->title}"]);
        }

        return $events->filter(fn ($e) => $e['date'] !== null)->sortBy('date')
            ->map(fn ($e) => ['date' => $e['date']->format('d/m/Y'), 'label' => $e['label']])->values()->all();
    }

    /** @param  Collection<int, Application>  $applications */
    private function genderSplit(Collection $applications): array
    {
        $total = $applications->count();
        $women = $applications->filter(fn ($a) => $a->gender?->value === 'F')->count();
        $men = $applications->filter(fn ($a) => $a->gender?->value === 'M')->count();

        return [
            'total' => $total, 'femmes' => $women, 'hommes' => $men, 'non_precise' => $total - $women - $men,
            'taux_femmes' => $total ? round($women / $total * 100, 1) : null,
        ];
    }
}
