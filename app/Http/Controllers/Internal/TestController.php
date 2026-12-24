<?php

namespace App\Http\Controllers\Internal;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Enums\TestType;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\SaveTestRequest;
use App\Models\AuditLog;
use App\Models\InterviewScore;
use App\Models\JobPosting;
use App\Models\QcmAttempt;
use App\Models\QcmQuestion;
use App\Models\Test;
use App\Services\QcmService;
use App\Services\ScoringRules;
use App\Services\TestService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Épreuves d'un avis (RH) : définition, convocations, notes en masse, émargement. */
class TestController extends Controller
{
    public function index(Request $request, JobPosting $posting): Response
    {
        Gate::authorize('view', $posting);

        return Inertia::render('interne/epreuves/Index', [
            'posting' => JobPostingController::summary($posting),
            'tests' => $posting->tests()->withCount(['participations as convoked_count' => fn ($q) => $q->whereNotNull('convoked_at'), 'participations as scored_count' => fn ($q) => $q->whereNotNull('score')->orWhere('absent', true)])
                ->get()->map(fn (Test $t) => self::present($t) + ['convoked_count' => $t->convoked_count, 'scored_count' => $t->scored_count]),
            'types' => TestType::options(),
            'eligible' => $posting->applications()->whereIn('status', [ApplicationStatus::Preselectionne, ApplicationStatus::Convoque])->count(),
            'can' => ['manage' => $request->user()->can('manage', $posting)],
        ]);
    }

    public function store(SaveTestRequest $request, JobPosting $posting): RedirectResponse
    {
        $test = $posting->tests()->create([...$request->safe()->except('rules_reason'), 'position' => (int) $posting->tests()->max('position') + 1]);
        AuditLog::record('epreuve.creation', $test, "Épreuve « {$test->title} » créée pour {$posting->reference}");

        return redirect()->route('epreuves.show', $test)->with('success', 'Épreuve créée.');
    }

    public function update(SaveTestRequest $request, Test $test, ScoringRules $rules): RedirectResponse
    {
        $data = $request->safe()->except('rules_reason');
        if ($test->participations()->exists() && $data['type'] !== $test->type->value) {
            throw new BusinessRuleException('Le type d\'une épreuve ne peut plus changer une fois des candidats convoqués.');
        }
        DB::transaction(function () use ($rules, $test, $data, $request) {
            $rules->checkTestChange($test, $data, $request->user(), $request->validated('rules_reason'));
            $test->update($data);
        });

        return back()->with('success', 'Épreuve mise à jour.');
    }

    public function destroy(Test $test): RedirectResponse
    {
        Gate::authorize('manage', $test->posting);
        if ($test->participations()->exists()) {
            throw new BusinessRuleException('Cette épreuve a des candidats convoqués ou notés : elle ne peut plus être supprimée.');
        }
        $posting = $test->posting;
        AuditLog::record('epreuve.suppression', $test, "Épreuve « {$test->title} » supprimée de {$posting->reference}");
        $test->delete();

        return redirect()->route('epreuves.index', $posting)->with('success', 'Épreuve supprimée.');
    }

    public function show(Request $request, Test $test, QcmService $qcm, ScoringRules $rules): Response
    {
        $posting = $test->posting;
        Gate::authorize('view', $posting);
        $qcm->finalizeExpired();

        $participations = $test->participations()->with('attempt')->get()->keyBy('application_id');
        $interviewers = InterviewScore::query()->whereIn('interview_question_id', $test->interviewQuestions()->select('id'))
            ->selectRaw('application_id, count(distinct user_id) as n')->groupBy('application_id')->pluck('n', 'application_id');
        $applications = $posting->applications()
            ->where(fn ($q) => $q->whereIn('status', ApplicationStatus::inRace())->orWhereIn('id', $participations->keys()))
            ->orderBy('last_name')->orderBy('first_name')->get();

        return Inertia::render('interne/epreuves/Show', [
            'posting' => JobPostingController::summary($posting),
            'test' => self::present($test) + [
                'scheduled_at_input' => $test->scheduled_at?->format('Y-m-d\TH:i'),
                // Même règle que destroy() : une épreuve avec des convoqués ou des notes reste.
                'deletable' => $participations->isEmpty(),
            ],
            'types' => TestType::options(),
            'participants' => $applications->map(function ($a) use ($participations, $test, $interviewers) {
                $p = $participations->get($a->id);

                return [
                    'id' => $a->id, 'full_name' => $a->full_name, 'reference' => $a->reference, 'email' => $a->email,
                    'status' => $a->status->value, 'status_label' => $a->status->label(),
                    'convocable' => in_array($a->status, [ApplicationStatus::Preselectionne, ApplicationStatus::Convoque], true) && $p?->convoked_at === null,
                    'convoked_at' => $p?->convoked_at?->format('d/m/Y H:i'),
                    'reminded' => $p?->reminder_sent_at !== null,
                    'absent' => (bool) $p?->absent,
                    'score' => $p?->score,
                    'comment' => $p?->comment,
                    'below_threshold' => $p && $test->eliminatory_threshold !== null && ($p->absent || ($p->score !== null && $p->score < $test->eliminatory_threshold)),
                    'qcm_state' => $p?->attempt ? ($p->attempt->submitted_at ? 'terminé' : 'en cours') : null,
                    'interviewers' => (int) ($interviewers[$a->id] ?? 0),
                ];
            }),
            'questions' => $test->interviewQuestions->map->only(['id', 'label', 'max_score']),
            'rulesLocked' => $rules->testsScored($posting),
            'questionsLocked' => $interviewers->isNotEmpty(),
            'qcm' => $test->type === TestType::Qcm ? [
                'selected' => $test->qcmQuestions->pluck('id'),
                'bank' => QcmQuestion::query()->where('is_active', true)->orderBy('category')->orderBy('id')->get()->map->only(['id', 'category', 'text', 'points']),
                'locked' => QcmAttempt::query()->whereIn('test_participation_id', $test->participations()->select('id'))->exists(),
            ] : null,
            'can' => [
                'manage' => $request->user()->can('manage', $posting),
                'convoke' => $request->user()->can('manage', $posting) && $posting->status === PostingStatus::Epreuves,
                'results' => $request->user()->can('manage', $posting) && in_array($posting->status, [PostingStatus::Epreuves, PostingStatus::Deliberation], true),
            ],
        ]);
    }

    public function convoke(Request $request, Test $test, TestService $service): RedirectResponse
    {
        Gate::authorize('manage', $test->posting);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']]);
        $count = $service->convoke($test, $data['ids'], $request->user());

        return back()->with($count ? 'success' : 'error', $count ? "{$count} convocation(s) envoyée(s) par e-mail." : 'Aucun candidat à convoquer parmi la sélection.');
    }

    public function saveResults(Request $request, Test $test, TestService $service): RedirectResponse
    {
        Gate::authorize('manage', $test->posting);
        $data = $request->validate([
            'results' => ['required', 'array'],
            'results.*.score' => ['nullable', 'numeric', 'min:0', 'max:'.$test->max_score],
            'results.*.absent' => ['boolean'],
            'results.*.comment' => ['nullable', 'string', 'max:500'],
        ], ['results.*.score.max' => 'Une note dépasse le barème de l\'épreuve ('.$test->max_score.').']);
        $saved = $service->saveResults($test, $data['results'], $request->user());

        return back()->with('success', "Notes enregistrées pour {$saved} candidat(s).");
    }

    /** Liste d'émargement à imprimer pour le jour de l'épreuve. */
    public function attendance(Test $test): HttpResponse
    {
        Gate::authorize('view', $test->posting);
        $rows = $test->participations()->whereNotNull('convoked_at')->with('application')->get()
            ->filter(fn ($p) => $p->application->status !== ApplicationStatus::Desiste)->sortBy(fn ($p) => $p->application->full_name)->values();

        return Pdf::loadView('pdf.emargement', ['test' => $test, 'posting' => $test->posting, 'rows' => $rows])
            ->download("emargement-{$test->posting->reference}-{$test->id}.pdf");
    }

    /** Questions de la grille d'entretien. Figées dès qu'un membre a noté. */
    public function saveInterviewQuestions(Request $request, Test $test): RedirectResponse
    {
        Gate::authorize('manage', $test->posting);
        abort_unless($test->type === TestType::Entretien, 404);
        $data = $request->validate([
            'questions' => ['present', 'array', 'max:30'],
            'questions.*.id' => ['nullable', 'integer'],
            'questions.*.label' => ['required', 'string', 'max:500'],
            'questions.*.max_score' => ['required', 'numeric', 'gt:0', 'max:100'],
        ]);
        if (InterviewScore::query()->whereIn('interview_question_id', $test->interviewQuestions()->select('id'))->exists()) {
            throw new BusinessRuleException('La grille d\'entretien est verrouillée : des notes ont déjà été saisies.');
        }
        $kept = [];
        foreach (array_values($data['questions']) as $position => $q) {
            $question = isset($q['id']) ? $test->interviewQuestions()->whereKey($q['id'])->first() : null;
            $attributes = ['label' => $q['label'], 'max_score' => $q['max_score'], 'position' => $position];
            $question ? $question->update($attributes) : $question = $test->interviewQuestions()->create($attributes);
            $kept[] = $question->id;
        }
        $test->interviewQuestions()->whereNotIn('id', $kept)->delete();

        return back()->with('success', 'Grille d\'entretien enregistrée.');
    }

    /** Sélection des questions du QCM dans la banque. Figée dès qu'un candidat a commencé. */
    public function saveQcm(Request $request, Test $test): RedirectResponse
    {
        Gate::authorize('manage', $test->posting);
        abort_unless($test->type === TestType::Qcm, 404);
        $data = $request->validate(['question_ids' => ['required', 'array', 'min:1', 'max:100'], 'question_ids.*' => ['integer', 'exists:qcm_questions,id']]);

        if (QcmAttempt::query()->whereIn('test_participation_id', $test->participations()->select('id'))->exists()) {
            throw new BusinessRuleException('Le QCM est verrouillé : un candidat a déjà commencé le test.');
        }
        $test->qcmQuestions()->sync(collect($data['question_ids'])->values()->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all());

        return back()->with('success', count($data['question_ids']).' question(s) retenue(s) pour ce QCM.');
    }

    public static function present(Test $t): array
    {
        return [
            'id' => $t->id,
            'title' => $t->title,
            'type' => $t->type->value,
            'type_label' => $t->type->label(),
            'scheduled_at' => $t->scheduled_at?->translatedFormat('l j F Y à H\hi'),
            'location' => $t->location,
            'visio_link' => $t->visio_link,
            'max_score' => $t->max_score,
            'weight' => $t->weight,
            'eliminatory_threshold' => $t->eliminatory_threshold,
            'duration_minutes' => $t->duration_minutes,
            'instructions' => $t->instructions,
        ];
    }
}
