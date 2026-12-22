<?php

namespace App\Http\Controllers\Internal;

use App\Enums\ContractType;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\SaveRecruitmentRequest;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\RecruitmentRequest;
use App\Models\User;
use App\Services\Notifier;
use App\Services\PostingWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Demandes de recrutement : brouillon → soumise → validée ou rejetée par le DRH. */
class RecruitmentRequestController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', RecruitmentRequest::class);
        $user = $request->user();

        $requests = RecruitmentRequest::query()->with(['user:id,name', 'department:id,name', 'posting:id,recruitment_request_id,reference,status'])
            ->when(! $user->isHr(), fn ($q) => $q->where('user_id', $user->id))
            // Le RH ne voit pas les brouillons des autres.
            ->when($user->isHr(), fn ($q) => $q->where(fn ($w) => $w->where('status', '!=', RequestStatus::Brouillon)->orWhere('user_id', $user->id)))
            ->when($request->query('statut'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate(15)->withQueryString()
            ->through(fn (RecruitmentRequest $r) => $this->present($r, $user));

        return Inertia::render('interne/demandes/Index', [
            'requests' => $requests,
            'statuses' => RequestStatus::options(),
            'filter' => $request->query('statut'),
            'canCreate' => $user->can('create', RecruitmentRequest::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', RecruitmentRequest::class);

        return Inertia::render('interne/demandes/Form', $this->formOptions());
    }

    public function store(SaveRecruitmentRequest $request): RedirectResponse
    {
        Gate::authorize('create', RecruitmentRequest::class);

        $record = RecruitmentRequest::query()->create([
            ...$request->safe()->except('tor'),
            ...$this->storeTor($request),
            'user_id' => $request->user()->id,
            'status' => RequestStatus::Brouillon,
        ]);
        AuditLog::record('demande.creation', $record, "Demande de recrutement « {$record->title} » créée");

        return redirect()->route('demandes.show', $record)->with('success', 'Demande enregistrée en brouillon.');
    }

    public function show(Request $request, RecruitmentRequest $demande): Response
    {
        Gate::authorize('view', $demande);
        $demande->load(['user:id,name', 'department:id,name', 'decider:id,name', 'posting:id,recruitment_request_id,reference,status']);
        $user = $request->user();

        return Inertia::render('interne/demandes/Show', [
            'request' => $this->present($demande, $user) + [
                'justification' => $demande->justification,
                'rejection_reason' => $demande->rejection_reason,
                'decider' => $demande->decider?->name,
                'decided_at' => $demande->decided_at?->format('d/m/Y H:i'),
            ],
            'ownDecision' => $user->isDrh() && $demande->user_id === $user->id && $demande->status === RequestStatus::Soumise,
            'can' => [
                'update' => $user->can('update', $demande),
                'decide' => $user->can('decide', $demande),
                'convert' => $user->can('convert', $demande),
            ],
        ]);
    }

    public function edit(RecruitmentRequest $demande): Response
    {
        Gate::authorize('update', $demande);

        return Inertia::render('interne/demandes/Form', $this->formOptions() + ['request' => [
            ...$demande->only(['id', 'title', 'department_id', 'justification', 'budget_line', 'positions_count', 'location', 'tor_name']),
            'contract_type' => $demande->contract_type->value,
            'desired_start_date' => $demande->desired_start_date?->format('Y-m-d'),
        ]]);
    }

    public function update(SaveRecruitmentRequest $request, RecruitmentRequest $demande): RedirectResponse
    {
        Gate::authorize('update', $demande);
        $demande->update([...$request->safe()->except('tor'), ...$this->storeTor($request, $demande)]);

        return redirect()->route('demandes.show', $demande)->with('success', 'Demande mise à jour.');
    }

    public function submit(RecruitmentRequest $demande): RedirectResponse
    {
        Gate::authorize('update', $demande);

        $demande->update(['status' => RequestStatus::Soumise, 'submitted_at' => now(), 'rejection_reason' => null, 'decided_by' => null, 'decided_at' => null]);
        AuditLog::record('demande.soumission', $demande, "Demande « {$demande->title} » soumise au DRH");

        foreach (User::query()->where('role', Role::Drh)->where('is_active', true)->get() as $drh) {
            Notifier::send($drh->email, 'demande_soumise', [
                'demandeur' => $demande->user->name, 'poste' => $demande->title, 'nombre' => $demande->positions_count,
                'contrat' => $demande->contract_type->label(), 'lien' => route('demandes.show', $demande),
            ]);
        }

        return back()->with('success', 'Demande soumise au DRH pour validation.');
    }

    public function decide(Request $request, RecruitmentRequest $demande): RedirectResponse
    {
        Gate::authorize('decide', $demande);
        $data = $request->validate([
            'decision' => ['required', 'in:validee,rejetee'],
            'rejection_reason' => ['required_if:decision,rejetee', 'nullable', 'string', 'max:2000'],
        ]);
        $approved = $data['decision'] === 'validee';

        $demande->update([
            'status' => $approved ? RequestStatus::Validee : RequestStatus::Rejetee,
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
            'rejection_reason' => $approved ? null : $data['rejection_reason'],
        ]);
        AuditLog::record('demande.decision', $demande, "Demande « {$demande->title} » ".($approved ? 'validée' : 'rejetée'), array_filter(['motif' => $demande->rejection_reason]));

        Notifier::send($demande->user->email, $approved ? 'demande_validee' : 'demande_rejetee', [
            'prenom' => $demande->user->name, 'poste' => $demande->title,
            'motif' => (string) $demande->rejection_reason, 'lien' => route('demandes.show', $demande),
        ]);

        return back()->with('success', $approved ? 'Demande validée.' : 'Demande rejetée.');
    }

    /** Une demande validée devient un avis en brouillon, en un clic. */
    public function convert(Request $request, RecruitmentRequest $demande, PostingWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('convert', $demande);
        $posting = $workflow->createFromRequest($demande, $request->user());

        return redirect()->route('avis.edit', $posting)->with('success', "Avis {$posting->reference} créé en brouillon. Complétez-le puis publiez-le.");
    }

    public function tor(RecruitmentRequest $demande): StreamedResponse
    {
        Gate::authorize('view', $demande);
        abort_unless($demande->tor_path && Storage::disk('local')->exists($demande->tor_path), 404);

        return Storage::disk('local')->download($demande->tor_path, $demande->tor_name);
    }

    private function storeTor(SaveRecruitmentRequest $request, ?RecruitmentRequest $existing = null): array
    {
        if (! $request->hasFile('tor')) {
            return [];
        }
        if ($existing?->tor_path) {
            Storage::disk('local')->delete($existing->tor_path);
        }
        $file = $request->file('tor');

        return ['tor_path' => $file->store('demandes', 'local'), 'tor_name' => $file->getClientOriginalName()];
    }

    private function formOptions(): array
    {
        return ['contracts' => ContractType::options(), 'departments' => Department::query()->orderBy('name')->get(['id', 'name'])];
    }

    private function present(RecruitmentRequest $r, User $user): array
    {
        return [
            'id' => $r->id,
            'title' => $r->title,
            'author' => $r->user?->name,
            'department' => $r->department?->name,
            'contract' => $r->contract_type->label(),
            'positions_count' => $r->positions_count,
            'budget_line' => $r->budget_line,
            'location' => $r->location,
            'desired_start_date' => $r->desired_start_date?->format('d/m/Y'),
            'status' => $r->status->value,
            'status_label' => $r->status->label(),
            'submitted_at' => $r->submitted_at?->format('d/m/Y'),
            'has_tor' => (bool) $r->tor_path,
            'tor_name' => $r->tor_name,
            'posting' => $r->posting ? ['id' => $r->posting->id, 'reference' => $r->posting->reference, 'can_open' => $user->can('view', $r->posting)] : null,
        ];
    }
}
