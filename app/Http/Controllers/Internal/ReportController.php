<?php

namespace App\Http\Controllers\Internal;

use App\Enums\PostingStatus;
use App\Http\Controllers\Controller;
use App\Models\FinalReport;
use App\Models\JobPosting;
use App\Services\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Rapport final : génération versionnée par le RH, validation par le DRH. */
class ReportController extends Controller
{
    public function index(Request $request, JobPosting $posting): Response
    {
        Gate::authorize('view', $posting);
        $user = $request->user();

        return Inertia::render('interne/avis/Rapports', [
            'posting' => JobPostingController::summary($posting),
            'reports' => $posting->reports()->with(['generator:id,name', 'validator:id,name'])->get()->map(fn (FinalReport $r) => [
                'id' => $r->id, 'version' => $r->version, 'recommendation' => $r->recommendation,
                'generated_by' => $r->generator?->name, 'generated_at' => $r->created_at->format('d/m/Y H:i'),
                'validated_by' => $r->validator?->name, 'validated_at' => $r->validated_at?->format('d/m/Y H:i'),
                'can_validate' => $user->can('validate', $r),
            ]),
            'lastRecommendation' => $posting->reports()->first()?->recommendation,
            'can' => ['generate' => $user->can('manage', $posting) && $posting->status === PostingStatus::Deliberation, 'drh' => $user->isDrh()],
        ]);
    }

    public function store(Request $request, JobPosting $posting, ReportService $reports): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        $data = $request->validate(['recommendation' => ['required', 'string', 'min:10', 'max:10000']]);
        $report = $reports->generate($posting, $data['recommendation'], $request->user());

        return back()->with('success', "Rapport final généré (version {$report->version}). Le classement de cette version est figé.");
    }

    public function download(FinalReport $report): StreamedResponse
    {
        Gate::authorize('view', $report);
        abort_unless(Storage::disk('local')->exists($report->pdf_path), 404);

        return Storage::disk('local')->download($report->pdf_path, "PV-{$report->posting->reference}-v{$report->version}.pdf");
    }

    public function validateReport(Request $request, FinalReport $report, ReportService $reports): RedirectResponse
    {
        Gate::authorize('validate', $report);
        $sent = $reports->validate($report, $request->user(), $request->boolean('notify'));

        return back()->with('success', 'Rapport final validé : l\'avis est clôturé.'.($request->boolean('notify') ? " {$sent} réponse(s) envoyée(s) aux candidats." : ''));
    }
}
