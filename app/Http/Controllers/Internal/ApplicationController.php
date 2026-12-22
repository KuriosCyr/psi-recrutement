<?php

namespace App\Http\Controllers\Internal;

use App\Enums\ApplicationSource;
use App\Enums\ApplicationStatus;
use App\Enums\DocumentType;
use App\Enums\Gender;
use App\Exceptions\InvalidTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\ManualApplicationRequest;
use App\Models\Application;
use App\Models\JobPosting;
use App\Services\ApplicationStateMachine;
use App\Services\ApplicationSubmission;
use App\Services\DecisionService;
use App\Services\DuplicateDetector;
use App\Support\ApplicationPresenter;
use App\Support\Xlsx;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Traitement des dossiers d'un avis par le RH. */
class ApplicationController extends Controller
{
    private const SORTS = ['nom' => 'last_name', 'date' => 'created_at', 'statut' => 'status', 'ville' => 'city'];

    public function index(Request $request, JobPosting $posting, DuplicateDetector $duplicates): Response
    {
        Gate::authorize('view', $posting);
        $repeated = $duplicates->repeatedValues($posting);

        $applications = $this->filtered($request, $posting, $duplicates)->paginate(25)->withQueryString()
            ->through(fn (Application $a) => ApplicationPresenter::row($a) + [
                'duplicate' => $a->anonymized_at === null && ($repeated['emails']->contains($a->email) || $repeated['phones']->contains($a->phone_normalized)),
            ]);

        return Inertia::render('interne/dossiers/Index', [
            'posting' => JobPostingController::summary($posting),
            'applications' => $applications,
            'filters' => $request->only(['q', 'statut', 'source', 'genre', 'doublons', 'tri', 'sens']),
            'options' => ['statuses' => ApplicationStatus::options(), 'sources' => ApplicationSource::options(), 'genders' => Gender::options()],
            'duplicatesCount' => $duplicates->scopeDuplicates($posting->applications()->getQuery(), $posting)->count(),
            'can' => ['manage' => $request->user()->can('manage', $posting)],
        ]);
    }

    public function create(JobPosting $posting): Response
    {
        Gate::authorize('manage', $posting);

        return Inertia::render('interne/dossiers/Saisie', [
            'posting' => JobPostingController::summary($posting),
            'genders' => Gender::options(),
            'documentTypes' => DocumentType::options(),
        ]);
    }

    public function store(ManualApplicationRequest $request, JobPosting $posting, ApplicationSubmission $submission): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        $application = $submission->enterManually($posting, $request->safe()->except('files'), $request->validated('files') ?? [], $request->user());

        return redirect()->route('dossiers.show', $application)->with('success', "Dossier {$application->reference} enregistré.");
    }

    public function show(Request $request, Application $application, DuplicateDetector $duplicates, ApplicationStateMachine $machine): Response
    {
        Gate::authorize('view', $application->posting);
        $application->load(['statusLogs', 'posting']);

        return Inertia::render('interne/dossiers/Show', [
            'posting' => JobPostingController::summary($application->posting),
            'application' => ApplicationPresenter::dossier($application),
            'history' => $application->statusLogs->map(fn ($log) => [
                'from' => $log->from_status ? ApplicationStatus::from($log->from_status)->label() : null,
                'to' => ApplicationStatus::from($log->to_status)->label(),
                'actor' => $log->actor,
                'reason' => $log->reason,
                'at' => $log->created_at?->format('d/m/Y H:i'),
            ]),
            'duplicates' => $duplicates->duplicatesOf($application)->map(fn (Application $d) => [
                'id' => $d->id, 'reference' => $d->reference, 'full_name' => $d->full_name, 'email' => $d->email, 'phone' => $d->phone,
                'status_label' => $d->status->label(), 'source' => $d->source->label(),
                'same' => array_values(array_filter([$d->email && $d->email === $application->email ? 'e-mail' : null, $d->phone_normalized && $d->phone_normalized === $application->phone_normalized ? 'téléphone' : null])),
            ])->values(),
            'transitions' => $request->user()->can('manage', $application)
                ? collect($application->status->allowedTransitions())->filter(fn (ApplicationStatus $s) => $machine->can($application, $s))->map(fn (ApplicationStatus $s) => [
                    'value' => $s->value, 'label' => $s->label(), 'needs_reason' => $application->status->requiresReason($s),
                ])->values()
                : [],
        ]);
    }

    public function transition(Request $request, Application $application, ApplicationStateMachine $machine, DecisionService $decisions): RedirectResponse
    {
        Gate::authorize('manage', $application);
        $data = $request->validate(['status' => ['required', Rule::enum(ApplicationStatus::class)], 'reason' => ['nullable', 'string', 'max:1000']]);

        $machine->transition($application, ApplicationStatus::from($data['status']), $request->user(), $data['reason'] ?? null);
        $decisions->rankReserve($application->posting);

        return back()->with('success', 'Statut du dossier mis à jour.');
    }

    /** Action en masse : le même changement de statut sur plusieurs dossiers sélectionnés. */
    public function bulk(Request $request, JobPosting $posting, ApplicationStateMachine $machine, DecisionService $decisions): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::enum(ApplicationStatus::class)],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $to = ApplicationStatus::from($data['status']);
        $done = 0;
        $skipped = [];

        foreach ($posting->applications()->whereIn('id', $data['ids'])->get() as $application) {
            try {
                $machine->transition($application->setRelation('posting', $posting), $to, $request->user(), $data['reason'] ?? null);
                $done++;
            } catch (InvalidTransitionException $e) {
                $skipped[] = $application->reference;
            }
        }
        $decisions->rankReserve($posting);
        $message = "{$done} dossier(s) passé(s) à « {$to->label()} ».";

        return back()->with($done ? 'success' : 'error', $skipped ? $message.' Ignoré(s) car ce statut n\'est pas possible à cette étape ou le motif manque : '.implode(', ', $skipped).'.' : $message);
    }

    public function export(Request $request, JobPosting $posting, DuplicateDetector $duplicates): StreamedResponse
    {
        Gate::authorize('view', $posting);

        return Xlsx::download("dossiers-{$posting->reference}.xlsx", ['Dossiers' => [
            'headers' => ['Dossier', 'Nom', 'Prénom', 'Genre', 'E-mail', 'Téléphone', 'Ville', 'Source', 'Statut', 'Rang de réserve', 'Reçu le'],
            'rows' => $this->filtered($request, $posting, $duplicates)->get()->map(fn (Application $a) => [
                $a->reference, $a->last_name, $a->first_name, $a->gender?->label(), $a->email, $a->phone, $a->city,
                $a->source->label(), $a->status->label(), $a->reserve_rank, $a->created_at->format('d/m/Y H:i'),
            ]),
        ]]);
    }

    private function filtered(Request $request, JobPosting $posting, DuplicateDetector $duplicates): Builder
    {
        $sort = self::SORTS[$request->query('tri')] ?? 'created_at';
        $direction = $request->query('sens') === 'asc' || ($request->query('sens') === null && $sort !== 'created_at') ? 'asc' : 'desc';

        return $posting->applications()->getQuery()
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('last_name', 'like', "%{$term}%")->orWhere('first_name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")->orWhere('reference', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")))
            ->when($request->query('statut'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('source'), fn ($q, $v) => $q->where('source', $v))
            ->when($request->query('genre'), fn ($q, $v) => $q->where('gender', $v))
            ->when($request->boolean('doublons'), fn ($q) => $duplicates->scopeDuplicates($q, $posting))
            ->orderBy($sort, $direction)->orderBy('id');
    }
}
