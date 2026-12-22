<?php

namespace App\Http\Controllers\Internal;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\JobPosting;
use App\Services\DecisionService;
use App\Services\ReportService;
use App\Services\Scoring\PostingScoreService;
use App\Support\Xlsx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Synthèse finale (RH/DRH) : classement, décisions, réponses aux candidats, export du candidat retenu. */
class SynthesisController extends Controller
{
    public function show(Request $request, JobPosting $posting, PostingScoreService $scores): Response
    {
        Gate::authorize('view', $posting);
        $tests = $posting->tests()->get();

        return Inertia::render('interne/avis/Synthese', [
            'posting' => JobPostingController::summary($posting),
            'tests' => $tests->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'max_score' => $t->max_score, 'weight' => $t->weight, 'threshold' => $t->eliminatory_threshold]),
            'rows' => $scores->ranking($posting)->map(fn (array $row) => [
                'id' => $row['application']->id,
                'full_name' => $row['application']->full_name,
                'reference' => $row['application']->reference,
                'gender' => $row['application']->gender?->value,
                'status' => $row['application']->status->value,
                'status_label' => $row['application']->status->label(),
                'reserve_rank' => $row['application']->reserve_rank,
                'missing' => $row['missing'],
                'notified' => $row['application']->decision_notified_at !== null,
                'rank' => $row['rank'],
                'screening' => $row['screening'],
                'tests' => $row['tests'],
                'tests_score' => $row['tests_score'],
                'final' => $row['final'],
                'classable' => $row['classable'],
                'complete' => $row['complete'],
                'reasons' => $row['reasons'],
            ]),
            'settings' => $posting->scoringSettings(),
            'pendingNotifications' => $posting->applications()->whereIn('status', [ApplicationStatus::Retenu, ApplicationStatus::Reserve, ApplicationStatus::NonRetenu, ApplicationStatus::Ecarte])
                ->whereNull('decision_notified_at')->whereNull('withdrawn_at')->whereNull('anonymized_at')->count(),
            'can' => [
                'decide' => $request->user()->can('manage', $posting) && $posting->status === PostingStatus::Deliberation,
                'notify' => $request->user()->isHr() && $posting->status === PostingStatus::Termine,
            ],
        ]);
    }

    public function decide(Request $request, JobPosting $posting, DecisionService $decisions): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        $data = $request->validate([
            'decisions' => ['required', 'array', 'min:1'],
            'decisions.*' => ['required', 'in:retenu,reserve,non_retenu'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $changed = $decisions->decide($posting, $data['decisions'], $request->user(), $data['reason'] ?? null);
        $retained = $posting->applications()->where('status', ApplicationStatus::Retenu)->count();
        $message = "{$changed} décision(s) enregistrée(s).";

        return back()->with('success', $retained > $posting->positions_count
            ? $message." Attention : {$retained} candidats retenus pour {$posting->positions_count} poste(s)."
            : $message);
    }

    /** Envoi (ou reprise de l'envoi) des réponses aux candidats, après validation du rapport. */
    public function notify(Request $request, JobPosting $posting, ReportService $reports): RedirectResponse
    {
        Gate::authorize('view', $posting);
        $sent = $reports->notifyDecisions($posting);

        return back()->with('success', "{$sent} réponse(s) envoyée(s) aux candidats.");
    }

    public function hiredJson(Application $application, DecisionService $decisions): JsonResponse
    {
        $this->authorizeHired($application);

        return response()->json($decisions->hiredRecord($application), 200, [
            'Content-Disposition' => "attachment; filename=\"candidat-retenu-{$application->reference}.json\"",
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function hiredXlsx(Application $application, DecisionService $decisions): StreamedResponse
    {
        $this->authorizeHired($application);
        $record = $decisions->hiredRecord($application, withFiles: false);
        $pairs = fn (array $data) => collect($data)->map(fn ($v, $k) => [str_replace('_', ' ', ucfirst((string) $k)), $v])->values()->all();

        return Xlsx::download("candidat-retenu-{$application->reference}.xlsx", [
            'Fiche' => ['headers' => ['Champ', 'Valeur'], 'rows' => [...$pairs($record['candidat']), ...$pairs($record['poste']), ...$pairs($record['resultats']), ...$pairs($record['decision'])]],
            'Diplômes' => ['headers' => ['Diplôme', 'Spécialité', 'Établissement', 'Année'], 'rows' => collect($record['parcours']['educations'] ?? [])->map(fn ($e) => [$e['degree'] ?? '', $e['field'] ?? '', $e['institution'] ?? '', $e['year'] ?? ''])->all()],
            'Expériences' => ['headers' => ['Poste', 'Employeur', 'Début', 'Fin', 'Missions'], 'rows' => collect($record['parcours']['experiences'] ?? [])->map(fn ($e) => [$e['title'] ?? '', $e['employer'] ?? '', $e['start_date'] ?? '', $e['end_date'] ?? '', $e['description'] ?? ''])->all()],
            'Langues' => ['headers' => ['Langue', 'Niveau'], 'rows' => collect($record['parcours']['languages'] ?? [])->map(fn ($l) => [$l['language'] ?? '', $l['level'] ?? ''])->all()],
            'Pièces' => ['headers' => ['Type', 'Fichier', 'Format', 'Taille (octets)'], 'rows' => collect($record['pieces'])->map(fn ($p) => [$p['type'], $p['nom'], $p['mime'], $p['taille_octets']])->all()],
        ]);
    }

    private function authorizeHired(Application $application): void
    {
        Gate::authorize('view', $application->posting);
        abort_unless($application->status === ApplicationStatus::Retenu, 404);
        AuditLog::record('dossier.export_sirh', $application, "Export SIRH du candidat retenu {$application->reference}");
    }
}
