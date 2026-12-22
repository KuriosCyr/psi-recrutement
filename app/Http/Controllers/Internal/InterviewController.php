<?php

namespace App\Http\Controllers\Internal;

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Enums\TestType;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ConflictDeclaration;
use App\Models\InterviewScore;
use App\Models\JobPosting;
use App\Models\Test;
use App\Services\TestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Grille d'entretien structurée, remplie par chaque membre du comité. Chacun ne voit que ses notes. */
class InterviewController extends Controller
{
    public function index(Request $request, JobPosting $posting): Response
    {
        Gate::authorize('committee', $posting);
        $user = $request->user();
        $declarations = ConflictDeclaration::query()->where('user_id', $user->id)->where('job_posting_id', $posting->id)->get()->keyBy('application_id');

        $tests = $posting->tests()->where('type', TestType::Entretien)->with(['interviewQuestions', 'participations' => fn ($q) => $q->whereNotNull('convoked_at')->with('application')])->get();
        $mine = InterviewScore::query()->where('user_id', $user->id)
            ->whereIn('interview_question_id', $tests->flatMap->interviewQuestions->pluck('id'))->get()->groupBy('interview_question_id');

        return Inertia::render('interne/evaluations/Entretiens', [
            'posting' => JobPostingController::summary($posting),
            'canScore' => $user->can('evaluate', $posting) && $posting->status === PostingStatus::Epreuves,
            'tests' => $tests->map(fn (Test $t) => TestController::present($t) + [
                'questions_count' => $t->interviewQuestions->count(),
                'candidates' => $t->participations->filter(fn ($p) => $p->application->status !== ApplicationStatus::Desiste)
                    ->sortBy(fn ($p) => $p->application->full_name)->values()->map(fn ($p) => [
                        'id' => $p->application_id, 'full_name' => $p->application->full_name, 'absent' => $p->absent,
                        'declared' => $declarations->has($p->application_id),
                        'has_conflict' => (bool) $declarations->get($p->application_id)?->has_conflict,
                        'scored' => $t->interviewQuestions->every(fn ($q) => $mine->get($q->id, collect())->contains('application_id', $p->application_id)) && $t->interviewQuestions->isNotEmpty(),
                    ]),
            ]),
        ]);
    }

    public function show(Request $request, Test $test, Application $application): Response
    {
        $posting = $test->posting;
        Gate::authorize('committee', $posting);
        abort_unless($test->type === TestType::Entretien && $application->job_posting_id === $posting->id, 404);
        abort_unless($test->participations()->where('application_id', $application->id)->whereNotNull('convoked_at')->exists(), 404);
        $user = $request->user();

        $declaration = ConflictDeclaration::query()->where('user_id', $user->id)->where('application_id', $application->id)->first();
        abort_if($declaration?->has_conflict, 403, 'Conflit d\'intérêts déclaré sur ce candidat.');
        $mine = InterviewScore::query()->where('user_id', $user->id)->where('application_id', $application->id)->get()->keyBy('interview_question_id');

        return Inertia::render('interne/evaluations/Entretien', [
            'posting' => JobPostingController::summary($posting),
            'test' => TestController::present($test),
            'candidate' => ['id' => $application->id, 'full_name' => $application->full_name, 'reference' => $application->reference],
            'questions' => $test->interviewQuestions->map(fn ($q) => [
                'id' => $q->id, 'label' => $q->label, 'max_score' => $q->max_score, 'score' => $mine->get($q->id)?->score, 'comment' => $mine->get($q->id)?->comment,
            ]),
            'canScore' => $user->can('evaluate', $posting) && $posting->status === PostingStatus::Epreuves && $declaration !== null,
            'declared' => $declaration !== null,
        ]);
    }

    public function store(Request $request, Test $test, Application $application, TestService $service): RedirectResponse
    {
        Gate::authorize('evaluate', $test->posting);
        abort_unless($test->type === TestType::Entretien && $application->job_posting_id === $test->job_posting_id, 404);

        $rules = ['scores' => ['required', 'array']];
        foreach ($test->interviewQuestions as $question) {
            $rules["scores.{$question->id}.score"] = ['required', 'numeric', 'min:0', 'max:'.$question->max_score];
            $rules["scores.{$question->id}.comment"] = ['nullable', 'string', 'max:1000'];
        }
        $data = $request->validate($rules, ['scores.*.score.required' => 'Notez chaque question.', 'scores.*.score.max' => 'La note dépasse le barème de la question.']);
        $service->saveInterviewScores($test, $application, $request->user(), $data['scores']);

        return back()->with('success', 'Votre grille d\'entretien est enregistrée.');
    }
}
