<?php

namespace App\Http\Controllers\Candidate;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Services\ApplicationStateMachine;
use App\Support\ApplicationPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Tableau de bord du candidat : ses candidatures, leur statut public, ses convocations. */
class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $candidate = $request->user('candidate');

        return Inertia::render('candidat/Tableau', [
            'applications' => $candidate->applications()->with(['posting', 'participations.test'])->latest()->get()
                ->map(fn (Application $a) => ApplicationPresenter::forCandidate($a)),
            'profileComplete' => $candidate->documents()->exists() && $candidate->phone !== null,
        ]);
    }

    public function withdraw(Request $request, Application $application, ApplicationStateMachine $machine): RedirectResponse
    {
        abort_unless($application->candidate_id === $request->user('candidate')->id, 404);
        $machine->transition($application, ApplicationStatus::Desiste, null, 'Désistement du candidat', 'Candidat');

        return back()->with('success', 'Votre désistement est enregistré.');
    }
}
