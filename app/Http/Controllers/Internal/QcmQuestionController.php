<?php

namespace App\Http\Controllers\Internal;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\QcmAttempt;
use App\Models\QcmQuestion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Banque de questions QCM, commune à tous les avis. */
class QcmQuestionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('hr');

        return Inertia::render('interne/qcm/Index', [
            'questions' => QcmQuestion::query()
                ->when($request->query('categorie'), fn ($q, $c) => $q->where('category', $c))
                ->orderBy('category')->orderByDesc('id')->paginate(30)->withQueryString()
                ->through(fn (QcmQuestion $q) => $q->only(['id', 'category', 'text', 'options', 'correct_option', 'points', 'is_active'])),
            'categories' => QcmQuestion::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'filter' => $request->query('categorie'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('hr');
        QcmQuestion::query()->create($this->validated($request));

        return back()->with('success', 'Question ajoutée à la banque.');
    }

    public function update(Request $request, QcmQuestion $question): RedirectResponse
    {
        Gate::authorize('hr');
        $question->fill($this->validated($request));
        if ($question->isDirty(['text', 'options', 'correct_option', 'points']) && $this->alreadyTaken($question)) {
            throw new BusinessRuleException('Un candidat a déjà répondu à cette question : son contenu et son corrigé sont figés. Créez une nouvelle question pour les prochains tests.');
        }
        $question->save();

        return back()->with('success', 'Question mise à jour.');
    }

    /** Une question déjà utilisée dans un QCM est désactivée, pas supprimée. */
    public function destroy(QcmQuestion $question): RedirectResponse
    {
        Gate::authorize('hr');
        DB::table('qcm_question_test')->where('qcm_question_id', $question->id)->exists()
            ? $question->update(['is_active' => false])
            : $question->delete();

        return back()->with('success', 'Question retirée de la banque.');
    }

    private function alreadyTaken(QcmQuestion $question): bool
    {
        $testIds = DB::table('qcm_question_test')->where('qcm_question_id', $question->id)->select('test_id');

        return QcmAttempt::query()->whereHas('participation', fn ($q) => $q->whereIn('test_id', $testIds))->exists();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'max:100'],
            'text' => ['required', 'string', 'max:2000'],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*' => ['required', 'string', 'max:500'],
            'correct_option' => ['required', 'integer', 'min:0'],
            'points' => ['required', 'numeric', 'gt:0', 'max:100'],
            'is_active' => ['boolean'],
        ]);
        $data['options'] = array_values($data['options']);
        abort_if($data['correct_option'] >= count($data['options']), 422, 'La bonne réponse doit être l\'une des options.');

        return $data;
    }
}
