<?php

namespace App\Http\Controllers\Publique;

use App\Enums\PostingStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\TestParticipation;
use App\Services\QcmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Passage d'un QCM par le candidat, grâce au lien personnel reçu dans sa convocation. */
class QcmController extends Controller
{
    public function show(string $token, QcmService $qcm): Response
    {
        $participation = $this->find($token);
        $test = $participation->test;
        $attempt = $participation->attempt;
        $open = $test->posting->status === PostingStatus::Epreuves;
        $running = $open && $attempt && $attempt->submitted_at === null && now()->lte($attempt->deadline_at->addSeconds(QcmService::GRACE_SECONDS));
        $unavailable = null;
        if (! $attempt) {
            try {
                $qcm->guardAvailable($participation);
            } catch (BusinessRuleException $e) {
                $unavailable = $e->getMessage();
            }
        } elseif (! $open && $attempt->submitted_at === null) {
            $unavailable = 'Ce test est clos.';
        }

        return Inertia::render('public/Qcm', [
            'token' => $token,
            'test' => ['title' => $test->title, 'posting' => $test->posting->title, 'duration' => $test->duration_minutes, 'count' => $test->qcmQuestions->count(), 'instructions' => $test->instructions],
            'state' => $unavailable ? 'indisponible' : (! $attempt ? 'intro' : ($running ? 'en_cours' : 'termine')),
            'message' => $unavailable,
            'remaining' => $running ? max(0, (int) now()->diffInSeconds($attempt->deadline_at, false)) : 0,
            // Les bonnes réponses ne sont jamais envoyées au navigateur.
            'saved' => (object) ($running ? ($attempt->answers ?? []) : []),
            'questions' => $running ? $test->qcmQuestions->map(fn ($q) => ['id' => $q->id, 'text' => $q->text, 'options' => $q->options]) : [],
        ]);
    }

    public function start(string $token, QcmService $qcm): RedirectResponse
    {
        $qcm->start($this->find($token));

        return redirect()->route('qcm.show', $token);
    }

    public function submit(Request $request, string $token, QcmService $qcm): RedirectResponse
    {
        $participation = $this->find($token);
        abort_unless($participation->attempt, 404);
        $data = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'integer', 'min:0', 'max:10']]);
        $qcm->submit($participation->attempt, $data['answers'] ?? []);

        return redirect()->route('qcm.show', $token)->with('success', 'Vos réponses sont enregistrées. Merci.');
    }

    /** Enregistrement automatique pendant le test. */
    public function draft(Request $request, string $token, QcmService $qcm): JsonResponse
    {
        $participation = $this->find($token);
        abort_unless($participation->attempt, 404);
        $data = $request->validate(['answers' => ['present', 'array'], 'answers.*' => ['nullable', 'integer', 'min:0', 'max:10']]);

        return response()->json(['saved' => $qcm->saveDraft($participation->attempt, $data['answers'])]);
    }

    private function find(string $token): TestParticipation
    {
        return TestParticipation::query()->with(['test.posting', 'test.qcmQuestions', 'application', 'attempt'])->where('qcm_token', $token)->firstOrFail();
    }
}
