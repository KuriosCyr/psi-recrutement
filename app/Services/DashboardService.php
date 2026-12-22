<?php

namespace App\Services;

use App\Enums\ApplicationSource;
use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Models\Application;
use App\Models\FinalReport;
use App\Models\JobPosting;
use App\Models\TestParticipation;
use Illuminate\Support\Collection;

/** Indicateurs de pilotage RH. */
class DashboardService
{
    public function __construct(private ScreeningService $screening) {}

    public function stats(): array
    {
        $active = JobPosting::query()->whereIn('status', PostingStatus::active())->with('department:id,name')->orderBy('closes_at')->get();
        $recent = JobPosting::query()->whereNotIn('status', [PostingStatus::Brouillon, PostingStatus::Annule])->where('created_at', '>=', now()->subYear())->pluck('id');

        return [
            'by_stage' => collect(PostingStatus::active())->map(fn (PostingStatus $s) => ['value' => $s->value, 'label' => $s->label(), 'n' => $active->where('status', $s)->count()])->all(),
            'average_days' => $this->averageDaysToHire(),
            'postings' => $this->postingRows($active),
            'gender' => $this->genderFunnel($recent),
            'late' => $this->lateEvaluations($active->where('status', PostingStatus::Preselection)),
        ];
    }

    /** Délai moyen de recrutement : de la publication à la validation du rapport final, sur 12 mois. */
    public function averageDaysToHire(): ?float
    {
        $durations = FinalReport::query()->whereNotNull('validated_at')->where('validated_at', '>=', now()->subYear())
            ->with('posting:id,published_at')->get()
            ->filter(fn ($r) => $r->posting?->published_at !== null)
            ->map(fn ($r) => $r->posting->published_at->diffInDays($r->validated_at));

        return $durations->isEmpty() ? null : round($durations->avg(), 1);
    }

    /** Candidatures par avis et par source. */
    private function postingRows(Collection $postings): array
    {
        $counts = Application::query()->whereIn('job_posting_id', $postings->pluck('id'))
            ->toBase()->selectRaw('job_posting_id, source, count(*) as n')->groupBy('job_posting_id', 'source')->get()->groupBy('job_posting_id');

        return $postings->map(function (JobPosting $p) use ($counts) {
            $bySource = $counts->get($p->id, collect())->pluck('n', 'source');

            return [
                'id' => $p->id, 'reference' => $p->reference, 'title' => $p->title, 'department' => $p->department?->name,
                'status' => $p->status->value, 'status_label' => $p->status->label(), 'closes_at' => $p->closes_at?->format('d/m/Y'),
                'total' => (int) $bySource->sum(),
                'sources' => collect(ApplicationSource::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($bySource[$s->value] ?? 0)])->all(),
            ];
        })->values()->all();
    }

    /** Taux de femmes à chaque étape, sur les avis des 12 derniers mois. */
    private function genderFunnel(Collection $postingIds): array
    {
        $applications = Application::query()->whereIn('job_posting_id', $postingIds)->get(['id', 'gender', 'status']);
        $convoked = TestParticipation::query()->whereNotNull('convoked_at')->whereIn('application_id', $applications->pluck('id'))->distinct()->pluck('application_id');
        $stage = function (string $label, Collection $set) {
            $women = $set->filter(fn ($a) => $a->gender?->value === 'F')->count();

            return ['label' => $label, 'total' => $set->count(), 'femmes' => $women, 'taux' => $set->count() ? round($women / $set->count() * 100, 1) : null];
        };

        return [
            $stage('Dossiers reçus', $applications),
            $stage('Présélectionnés', $applications->whereIn('status', ApplicationStatus::inRace())),
            $stage('Convoqués', $applications->whereIn('id', $convoked)),
            $stage('Retenus', $applications->where('status', ApplicationStatus::Retenu)),
        ];
    }

    private function lateEvaluations(Collection $postings): array
    {
        $rows = [];
        foreach ($postings as $posting) {
            foreach ($this->screening->progress($posting) as $p) {
                if ($p['pending'] > 0) {
                    $rows[] = ['posting_id' => $posting->id, 'reference' => $posting->reference, 'title' => $posting->title, 'member' => $p['member']->user->name, 'pending' => $p['pending'], 'total' => $p['total']];
                }
            }
        }

        return $rows;
    }
}
