<?php

namespace App\Http\Controllers\Internal;

use App\Enums\ApplicationStatus;
use App\Enums\ContractType;
use App\Enums\PostingStatus;
use App\Enums\PostingType;
use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\SavePostingRequest;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\JobPosting;
use App\Models\Setting;
use App\Services\PostingWorkflow;
use App\Services\ReportService;
use App\Services\ScoringRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Avis de recrutement côté RH : création, édition, étapes. */
class JobPostingController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', JobPosting::class);

        $postings = JobPosting::query()->with('department:id,name')->withCount('applications')
            ->when($request->query('statut'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w->where('title', 'like', "%{$term}%")->orWhere('reference', 'like', "%{$term}%")))
            ->latest()->paginate(15)->withQueryString()
            ->through(fn (JobPosting $p) => self::summary($p) + ['applications_count' => $p->applications_count, 'can_open' => $request->user()->can('view', $p)]);

        return Inertia::render('interne/avis/Index', [
            'postings' => $postings,
            'statuses' => PostingStatus::options(),
            'filters' => ['statut' => $request->query('statut'), 'q' => $request->query('q')],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', JobPosting::class);

        return Inertia::render('interne/avis/Form', $this->formOptions());
    }

    public function store(SavePostingRequest $request, PostingWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('create', JobPosting::class);

        $posting = $workflow->create($request->postingData(), $request->user());
        $this->syncQuestions($posting, $request->validated('questions') ?? []);
        AuditLog::record('avis.creation', $posting, "Avis {$posting->reference} créé");

        return redirect()->route('avis.show', $posting)->with('success', "Avis {$posting->reference} créé en brouillon.");
    }

    public function show(Request $request, JobPosting $posting, PostingWorkflow $workflow): Response
    {
        Gate::authorize('view', $posting);
        $posting->load(['department:id,name', 'creator:id,name', 'request:id,title,status', 'questions']);
        $drhOnly = $posting->status === PostingStatus::Brouillon && ! $request->user()->isDrh() && $workflow->lacksApprovedRequest($posting);
        $counts = $posting->applications()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return Inertia::render('interne/avis/Show', [
            'posting' => self::summary($posting) + [
                'summary' => $posting->summary,
                'description' => $posting->description,
                'profile' => $posting->profile,
                'creator' => $posting->creator?->name,
                'request' => $posting->request?->only(['id', 'title']),
                'public_url' => route('carrieres.show', $posting->slug),
                'is_open' => $posting->isOpen(),
                'grid_locked' => $posting->isGridLocked(),
                'settings' => $posting->scoringSettings(),
                'questions_count' => $posting->questions->count(),
            ],
            'counts' => [
                'total' => $counts->sum(),
                'by_status' => collect(ApplicationStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label(), 'n' => (int) ($counts[$s->value] ?? 0)])->all(),
                'committee' => $posting->committeeMembers()->count(),
                'criteria' => $posting->criteria()->count(),
                'tests' => $posting->tests()->count(),
                'reports' => $posting->reports()->count(),
            ],
            'transitions' => collect($posting->status->allowedTransitions())
                ->reject(fn (PostingStatus $s) => $s === PostingStatus::Termine || ($s === PostingStatus::Publie && $drhOnly))
                ->map(fn (PostingStatus $s) => ['value' => $s->value, 'label' => $s->label()])->values(),
            'needsDrh' => $drhOnly,
            'can' => ['manage' => $request->user()->can('manage', $posting)],
        ]);
    }

    public function edit(JobPosting $posting): Response
    {
        Gate::authorize('manage', $posting);
        $posting->load('questions');

        return Inertia::render('interne/avis/Form', $this->formOptions() + ['posting' => [
            ...$posting->only(['id', 'reference', 'title', 'department_id', 'location', 'positions_count', 'summary', 'description', 'profile']),
            'type' => $posting->type->value,
            'contract_type' => $posting->contract_type->value,
            'opens_at' => $posting->opens_at?->format('Y-m-d\TH:i'),
            'closes_at' => $posting->closes_at?->format('Y-m-d\TH:i'),
            'settings' => $posting->settings ?? (object) [],
            'rules_locked' => $posting->rules_locked_at !== null,
            'questions' => $posting->questions->map(fn ($q) => ['id' => $q->id, 'label' => $q->label, 'type' => $q->type->value, 'options' => $q->options ?? [], 'required' => $q->required])->all(),
        ]]);
    }

    public function update(SavePostingRequest $request, JobPosting $posting, ScoringRules $rules): RedirectResponse
    {
        Gate::authorize('manage', $posting);

        $data = $request->postingData();
        $data['settings'] = $rules->resolveSettings($posting, $data['settings'], $request->user(), $request->validated('rules_reason'));
        $posting->update($data);
        $this->syncQuestions($posting, $request->validated('questions') ?? []);
        AuditLog::record('avis.modification', $posting, "Avis {$posting->reference} modifié");

        return redirect()->route('avis.show', $posting)->with('success', 'Avis mis à jour.');
    }

    /** Changement d'étape (publier, clôturer, ouvrir la présélection, etc.). */
    public function transition(Request $request, JobPosting $posting, PostingWorkflow $workflow, ReportService $reports): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        $data = $request->validate(['status' => ['required', Rule::enum(PostingStatus::class)]]);
        $to = PostingStatus::from($data['status']);

        $workflow->transition($posting, $to, $request->user());

        $message = "Avis passé à l'étape « {$to->label()} ».";
        if ($to === PostingStatus::Annule && $waiting = $reports->awaitingReply($posting)->count()) {
            $message .= " {$waiting} candidat(s) restent à prévenir : onglet « Synthèse et décision ».";
        }

        return back()->with('success', $message);
    }

    /** Questions propres à l'avis : on ne supprime jamais une question qui a déjà des réponses. */
    private function syncQuestions(JobPosting $posting, array $questions): void
    {
        $kept = [];
        foreach (array_values($questions) as $position => $q) {
            $attributes = [
                'label' => $q['label'], 'type' => $q['type'], 'required' => (bool) ($q['required'] ?? false), 'position' => $position,
                'options' => $q['type'] === QuestionType::Choix->value ? array_values(array_filter($q['options'] ?? [])) : null,
            ];
            $existing = isset($q['id']) ? $posting->questions()->whereKey($q['id'])->first() : null;
            $existing ? $existing->update($attributes) : $existing = $posting->questions()->create($attributes);
            $kept[] = $existing->id;
        }
        $posting->questions()->whereNotIn('id', $kept)
            ->whereNotIn('id', fn ($q) => $q->select('posting_question_id')->from('application_answers'))->delete();
    }

    private function formOptions(): array
    {
        return [
            'types' => PostingType::options(),
            'contracts' => ContractType::options(),
            'questionTypes' => QuestionType::options(),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'defaults' => collect(JobPosting::SETTING_KEYS)->mapWithKeys(fn ($k) => [$k => (float) Setting::get($k)]),
        ];
    }

    public static function summary(JobPosting $p): array
    {
        return [
            'id' => $p->id,
            'reference' => $p->reference,
            'slug' => $p->slug,
            'title' => $p->title,
            'type' => $p->type->label(),
            'contract' => $p->contract_type->label(),
            'location' => $p->location,
            'department' => $p->department?->name,
            'positions_count' => $p->positions_count,
            'status' => $p->status->value,
            'status_label' => $p->status->label(),
            'opens_at' => $p->opens_at?->format('d/m/Y H:i'),
            'closes_at' => $p->closes_at?->format('d/m/Y H:i'),
            'frozen' => $p->isFrozen(),
        ];
    }
}
