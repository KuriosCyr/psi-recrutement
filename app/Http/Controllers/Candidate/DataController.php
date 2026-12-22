<?php

namespace App\Http\Controllers\Candidate;

use App\Http\Controllers\Controller;
use App\Services\CandidateDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** Droits sur les données personnelles : télécharger ses données, supprimer son compte. */
class DataController extends Controller
{
    public function show(Request $request): Response
    {
        $candidate = $request->user('candidate');

        return Inertia::render('candidat/Donnees', [
            'consent' => ['at' => $candidate->consent_at?->translatedFormat('j F Y à H\hi'), 'version' => $candidate->consent_version],
        ]);
    }

    public function export(Request $request, CandidateDataService $data): JsonResponse
    {
        return response()->json($data->export($request->user('candidate')), 200, [
            'Content-Disposition' => 'attachment; filename="mes-donnees-'.now()->format('Y-m-d').'.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function destroy(Request $request, CandidateDataService $data): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:candidate']]);
        $candidate = $request->user('candidate');

        Auth::guard('candidate')->logout();
        $data->deleteAccount($candidate);
        $request->session()->regenerateToken();

        return redirect()->route('carrieres.index')->with('success', 'Votre compte et vos données ont été supprimés.');
    }
}
