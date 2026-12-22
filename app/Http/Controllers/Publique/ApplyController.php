<?php

namespace App\Http\Controllers\Publique;

use App\Enums\ApplicationStatus;
use App\Enums\DocumentType;
use App\Enums\Gender;
use App\Http\Controllers\Controller;
use App\Http\Requests\Publique\ApplyRequest;
use App\Models\Application;
use App\Models\JobPosting;
use App\Services\ApplicationStateMachine;
use App\Services\ApplicationSubmission;
use App\Services\DocumentService;
use App\Support\ApplicationPresenter;
use App\Support\PostingPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Candidature en ligne, avec ou sans compte, et suivi par lien personnel. */
class ApplyController extends Controller
{
    public function create(Request $request, string $slug): Response|RedirectResponse
    {
        $posting = JobPosting::query()->with(['questions', 'department'])->where('slug', $slug)->firstOrFail();
        if (! $posting->isOpen()) {
            return redirect()->route('carrieres.show', $slug)->with('error', 'Cet avis n\'accepte plus de candidatures.');
        }
        $candidate = $request->user('candidate');

        return Inertia::render('public/Postuler', [
            'posting' => PostingPresenter::card($posting),
            'questions' => $posting->questions->map(fn ($q) => ['id' => $q->id, 'label' => $q->label, 'type' => $q->type->value, 'options' => $q->options ?? [], 'required' => $q->required]),
            'profile' => $candidate ? [
                'full_name' => $candidate->full_name,
                'email' => $candidate->email,
                'phone' => $candidate->phone,
                'documents' => $candidate->documents()->latest()->get()->map(fn ($d) => ['id' => $d->id, 'name' => $d->original_name, 'type' => $d->type->value, 'type_label' => $d->type->label()]),
                'already_applied' => $posting->applications()->where('candidate_id', $candidate->id)->where('status', '!=', ApplicationStatus::Desiste)->exists(),
            ] : null,
            'upload' => ['maxMb' => DocumentService::maxKilobytes() / 1024, 'extensions' => DocumentService::EXTENSIONS],
            'documentTypes' => DocumentType::options(),
            'genders' => Gender::options(),
        ]);
    }

    public function store(ApplyRequest $request, ApplicationSubmission $submission): RedirectResponse
    {
        $candidate = $request->user('candidate');
        $application = $submission->submitOnline($request->posting(), $request->validated(), $candidate);
        $message = "Votre candidature est bien envoyée. Numéro de dossier : {$application->reference}. Un e-mail de confirmation vous a été adressé.";

        return $candidate
            ? redirect()->route('candidat.tableau')->with('success', $message)
            : redirect()->route('suivi.show', [$application->reference, $application->tracking_token])->with('success', $message);
    }

    /** Suivi sans compte : lien personnel reçu par e-mail. */
    public function tracking(string $reference, string $token): Response
    {
        return Inertia::render('public/Suivi', [
            'application' => ApplicationPresenter::forCandidate($this->tracked($reference, $token)),
            'name' => $this->tracked($reference, $token)->first_name,
            'withdrawUrl' => route('suivi.withdraw', [$reference, $token]),
        ]);
    }

    public function withdraw(string $reference, string $token, ApplicationStateMachine $machine): RedirectResponse
    {
        $machine->transition($this->tracked($reference, $token), ApplicationStatus::Desiste, null, 'Désistement du candidat', 'Candidat');

        return back()->with('success', 'Votre désistement est enregistré.');
    }

    private function tracked(string $reference, string $token): Application
    {
        $application = Application::query()->with(['posting', 'participations.test'])->where('reference', $reference)->firstOrFail();
        abort_unless(hash_equals($application->tracking_token, $token), 404);

        return $application;
    }
}
