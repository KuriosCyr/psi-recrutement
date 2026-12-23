<?php

namespace App\Http\Controllers\Internal;

use App\Enums\PostingStatus;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\RecruitmentRequest;
use App\Services\DashboardService;
use App\Services\ScreeningService;
use App\Services\SystemHealth;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Tableau de bord : chacun voit ce qui le concerne ; le pilotage est réservé aux RH et DRH. */
class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $dashboard, ScreeningService $screening, SystemHealth $health): Response
    {
        $user = $request->user();

        return Inertia::render('Dashboard', [
            'health' => $user->isAdmin() ? $health->checks() : null,
            'pilotage' => $user->isHr() ? $dashboard->stats() : null,
            'toValidate' => $user->isDrh() ? RecruitmentRequest::query()->where('status', RequestStatus::Soumise)->with('user:id,name')->latest('submitted_at')->get()
                ->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'author' => $r->user?->name, 'submitted_at' => $r->submitted_at?->format('d/m/Y')]) : null,
            'myRequests' => $user->can('viewAny', RecruitmentRequest::class) && ! $user->isHr()
                ? RecruitmentRequest::query()->where('user_id', $user->id)->latest()->limit(8)->get()
                    ->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'status' => $r->status->value, 'status_label' => $r->status->label()]) : null,
            'myCommittees' => $user->committeeMemberships()->with('posting')->get()
                ->filter(fn ($m) => ! $m->posting->isFrozen())
                ->map(fn ($m) => [
                    'id' => $m->posting->id, 'title' => $m->posting->title, 'reference' => $m->posting->reference, 'role' => $m->role->label(),
                    'status' => $m->posting->status->value, 'status_label' => $m->posting->status->label(),
                    'pending' => $m->posting->status === PostingStatus::Preselection && $m->canScore()
                        ? (int) ($screening->progress($m->posting)->firstWhere(fn ($p) => $p['member']->user_id === $user->id)['pending'] ?? 0) : 0,
                ])->values(),
        ]);
    }

    public function pilotage(DashboardService $dashboard): Response
    {
        Gate::authorize('hr');

        return Inertia::render('interne/Pilotage', ['stats' => $dashboard->stats()]);
    }

    public function export(DashboardService $dashboard): StreamedResponse
    {
        Gate::authorize('hr');
        $stats = $dashboard->stats();

        return Xlsx::download('pilotage-recrutement-'.now()->format('Y-m-d').'.xlsx', [
            'Avis en cours' => [
                'headers' => ['Référence', 'Poste', 'Département', 'Étape', 'Clôture', 'Dossiers', 'En ligne', 'E-mail', 'Papier'],
                'rows' => collect($stats['postings'])->map(fn ($p) => [$p['reference'], $p['title'], $p['department'], $p['status_label'], $p['closes_at'], $p['total'], $p['sources']['en_ligne'], $p['sources']['email'], $p['sources']['papier']])->all(),
            ],
            'Avis par étape' => [
                'headers' => ['Étape', 'Nombre d\'avis'],
                'rows' => [...collect($stats['by_stage'])->map(fn ($s) => [$s['label'], $s['n']])->all(), ['Délai moyen de recrutement (jours, 12 mois)', $stats['average_days'] ?? 'n.d.']],
            ],
            'Femmes par étape' => [
                'headers' => ['Étape', 'Total', 'Femmes', 'Taux de femmes (%)'],
                'rows' => collect($stats['gender'])->map(fn ($g) => [$g['label'], $g['total'], $g['femmes'], $g['taux'] ?? 'n.d.'])->all(),
            ],
            'Évaluations en retard' => [
                'headers' => ['Avis', 'Poste', 'Membre', 'Dossiers restant à noter', 'Dossiers à évaluer'],
                'rows' => collect($stats['late'])->map(fn ($l) => [$l['reference'], $l['title'], $l['member'], $l['pending'], $l['total']])->all(),
            ],
        ]);
    }
}
