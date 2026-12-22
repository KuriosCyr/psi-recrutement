<?php

namespace App\Http\Controllers\Internal;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\SaveScoresRequest;
use App\Models\Application;
use App\Models\ConflictDeclaration;
use App\Models\JobPosting;
use App\Models\ScreeningScore;
use App\Services\ScreeningService;
use App\Support\ApplicationPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Espace du membre de comité. Évaluation à l'aveugle : aucune de ces pages
 * ne contient les notes, ni les déclarations, d'un autre membre.
 */
class EvaluationController extends Controller
{
    public function index(Request $request): Response
    {
        $memberships = $request->user()->committeeMemberships()->with('posting')->get();

        return Inertia::render('interne/evaluations/Index', [
            'postings' => $memberships->map(fn ($m) => JobPostingController::summary($m->posting) + [
                'role_label' => $m->role->label(),
                'open' => $m->posting->status === PostingStatus::Preselection,
                'tests_open' => in_array($m->posting->status, [PostingStatus::Epreuves, PostingStatus::Deliberation], true),
            ])->values(),
        ]);
    }

    /** Liste des dossiers à évaluer pour cet avis, avec mes déclarations et mon avancement. */
    public function posting(Request $request, JobPosting $posting, ScreeningService $screening): Response
    {
        Gate::authorize('committee', $posting);
        $user = $request->user();

        $declarations = ConflictDeclaration::query()->where('user_id', $user->id)->where('job_posting_id', $posting->id)->get()->keyBy('application_id');
        $myScores = ScreeningScore::query()->where('user_id', $user->id)
            ->whereIn('application_id', $posting->applications()->select('id'))->selectRaw('application_id, count(*) as n')->groupBy('application_id')->pluck('n', 'application_id');
        $criteriaCount = $posting->criteria()->count();

        // À évaluer : dossiers en examen. Consultables : ceux que j'ai déjà notés.
        $applications = $posting->applications()
            ->where(fn ($q) => $q->where('status', ApplicationStatus::EnExamen)->orWhereIn('id', $myScores->keys()))
            ->orderBy('last_name')->orderBy('first_name')->get();

        return Inertia::render('interne/evaluations/Avis', [
            'posting' => JobPostingController::summary($posting),
            'role' => $user->membershipFor($posting)->role->label(),
            'canScore' => $user->can('evaluate', $posting) && $posting->status === PostingStatus::Preselection,
            'criteriaCount' => $criteriaCount,
            'applications' => $applications->map(fn (Application $a) => [
                'id' => $a->id, 'full_name' => $a->full_name, 'city' => $a->city, 'reference' => $a->reference,
                'evaluable' => $a->status === ApplicationStatus::EnExamen,
                'declared' => $declarations->has($a->id),
                'has_conflict' => (bool) $declarations->get($a->id)?->has_conflict,
                'comment' => $declarations->get($a->id)?->comment,
                'scored' => (int) ($myScores[$a->id] ?? 0),
            ]),
        ]);
    }

    public function declare(Request $request, JobPosting $posting, ScreeningService $screening): RedirectResponse
    {
        Gate::authorize('evaluate', $posting);
        $data = $request->validate([
            'declarations' => ['required', 'array', 'min:1'],
            'declarations.*.has_conflict' => ['required', 'boolean'],
            'declarations.*.comment' => ['nullable', 'string', 'max:500'],
        ]);
        $screening->declareConflicts($posting, $request->user(), $data['declarations']);

        return back()->with('success', 'Vos déclarations sont enregistrées.');
    }

    public function show(Request $request, Application $application, ScreeningService $screening): Response|RedirectResponse
    {
        $posting = $application->posting;
        Gate::authorize('committee', $posting);
        $user = $request->user();

        // Un observateur consulte sans noter ; les autres membres déclarent d'abord leurs conflits d'intérêts.
        if ($user->membershipFor($posting)->canScore()) {
            $declaration = ConflictDeclaration::query()->where('user_id', $user->id)->where('application_id', $application->id)->first();
            if (! $declaration) {
                return redirect()->route('evaluations.posting', $posting)->with('error', 'Déclarez d\'abord si vous connaissez ce candidat.');
            }
            abort_if($declaration->has_conflict, 403, 'Conflit d\'intérêts déclaré sur ce candidat.');
        }

        // Uniquement MES notes.
        $mine = ScreeningScore::query()->where('user_id', $user->id)->where('application_id', $application->id)->get()->keyBy('screening_criterion_id');
        $next = $screening->evaluable($posting)->where('id', '!=', $application->id)
            ->whereNotIn('id', ScreeningScore::query()->where('user_id', $user->id)->select('application_id'))
            ->whereNotIn('id', ConflictDeclaration::query()->where('user_id', $user->id)->where('has_conflict', true)->select('application_id'))
            ->orderBy('last_name')->value('id');

        return Inertia::render('interne/evaluations/Dossier', [
            'posting' => JobPostingController::summary($posting),
            'application' => ApplicationPresenter::dossier($application),
            'criteria' => $posting->criteria->map(fn ($c) => [
                'id' => $c->id, 'label' => $c->label, 'guidance' => $c->guidance, 'type' => $c->type->value, 'max_score' => $c->max_score, 'weight' => $c->weight,
                'passed' => $mine->get($c->id)?->passed, 'score' => $mine->get($c->id)?->score, 'comment' => $mine->get($c->id)?->comment,
            ]),
            'canScore' => $user->can('evaluate', $posting) && $posting->status === PostingStatus::Preselection && $application->status === ApplicationStatus::EnExamen,
            'nextId' => $next,
        ]);
    }

    public function store(SaveScoresRequest $request, Application $application, ScreeningService $screening): RedirectResponse
    {
        Gate::authorize('evaluate', $application->posting);
        $screening->saveScores($application, $request->user(), $request->validated('scores'));

        return back()->with('success', 'Vos notes sont enregistrées.');
    }
}
