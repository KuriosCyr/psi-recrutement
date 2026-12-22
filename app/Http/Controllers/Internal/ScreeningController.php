<?php

namespace App\Http\Controllers\Internal;

use App\Enums\ApplicationStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\JobPosting;
use App\Services\ApplicationStateMachine;
use App\Services\Scoring\PostingScoreService;
use App\Services\ScreeningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Synthèse de présélection (RH/DRH) : toutes les notes, les écarts, l'avancement, la liste proposée. */
class ScreeningController extends Controller
{
    public function show(Request $request, JobPosting $posting, PostingScoreService $scores, ScreeningService $screening): Response
    {
        Gate::authorize('view', $posting);
        $members = $posting->committeeMembers()->with('user:id,name')->get();

        return Inertia::render('interne/avis/Preselection', [
            'posting' => JobPostingController::summary($posting),
            'criteria' => $posting->criteria->map(fn ($c) => ['id' => $c->id, 'label' => $c->label, 'type' => $c->type->value, 'max_score' => $c->max_score, 'weight' => $c->weight]),
            'evaluators' => $members->mapWithKeys(fn ($m) => [$m->user_id => $m->user->name]),
            'rows' => $scores->screening($posting)->map(fn (array $row) => [
                'id' => $row['application']->id,
                'full_name' => $row['application']->full_name,
                'reference' => $row['application']->reference,
                'status' => $row['application']->status->value,
                'status_label' => $row['application']->status->label(),
                'verdict' => $row['verdict'],
                'score' => $row['score'],
                'criteria' => $row['criteria'],
                'discrepancy' => $row['discrepancy'],
                'suggestion' => $row['suggestion'],
                'conflicts' => $row['conflicts'],
                'evaluators' => $row['evaluators'],
                'expected' => $row['expected'],
            ])->values(),
            'progress' => $screening->progress($posting)->map(fn (array $p) => [
                'name' => $p['member']->user->name, 'role' => $p['member']->role->label(),
                'total' => $p['total'], 'undeclared' => $p['undeclared'], 'conflicts' => $p['conflicts'], 'done' => $p['done'], 'pending' => $p['pending'],
                'last_reminded_at' => $p['member']->last_reminded_at?->format('d/m/Y H:i'),
            ])->values(),
            'settings' => $posting->scoringSettings(),
            'can' => ['manage' => $request->user()->can('manage', $posting) && $posting->status->value === 'preselection'],
        ]);
    }

    /**
     * Validation humaine de la liste : le RH confirme, dossier par dossier, la proposition automatique.
     * Les dossiers non cités restent en examen.
     */
    public function validateShortlist(Request $request, JobPosting $posting, ApplicationStateMachine $machine, PostingScoreService $scores): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        $data = $request->validate([
            'selected' => ['nullable', 'array'], 'selected.*' => ['integer'],
            'rejected' => ['nullable', 'array'], 'rejected.*' => ['integer'],
            'reason' => ['required_with:rejected', 'nullable', 'string', 'max:500'],
            'incomplete_reason' => ['nullable', 'string', 'max:300'],
        ]);
        $selected = $data['selected'] ?? [];
        $rejected = array_diff($data['rejected'] ?? [], $selected);

        $rows = $scores->screening($posting, [ApplicationStatus::EnExamen])->filter(fn (array $r) => in_array($r['application']->id, [...$selected, ...$rejected]));
        $this->guardEvaluated($rows, $data['incomplete_reason'] ?? null);

        DB::transaction(function () use ($rows, $posting, $machine, $request, $selected, $data) {
            foreach ($rows as $row) {
                $application = $row['application']->setRelation('posting', $posting);
                $note = $row['missing'] === [] ? '' : " (notes incomplètes, {$row['evaluators']} évaluateur(s) sur {$row['expected']} : ".trim($data['incomplete_reason']).')';
                in_array($application->id, $selected)
                    ? $machine->transition($application, ApplicationStatus::Preselectionne, $request->user(), 'Présélection validée par le RH'.$note)
                    : $machine->transition($application, ApplicationStatus::Ecarte, $request->user(), $data['reason'].$note);
            }
        });
        $kept = $rows->filter(fn (array $r) => in_array($r['application']->id, $selected))->count();

        return back()->with('success', $kept.' dossier(s) présélectionné(s), '.($rows->count() - $kept).' écarté(s).');
    }

    /** Sans aucune note, pas de décision. S'il manque des évaluateurs, il faut dire pourquoi on n'attend pas. */
    private function guardEvaluated(Collection $rows, ?string $reason): void
    {
        $unscored = $rows->where('evaluators', 0)->map(fn (array $r) => $r['application']->reference);
        if ($unscored->isNotEmpty()) {
            throw new BusinessRuleException('Aucun évaluateur n\'a noté : '.$unscored->implode(', ').'. Laissez ces dossiers en examen, ou écartez-les depuis leur fiche avec un motif.');
        }
        if (trim((string) $reason) === '' && $rows->contains(fn (array $r) => $r['missing'] !== [])) {
            throw ValidationException::withMessages(['incomplete_reason' => 'Des évaluateurs n\'ont pas encore noté certains de ces dossiers : indiquez pourquoi vous décidez sans eux.']);
        }
    }

    public function remind(JobPosting $posting, ScreeningService $screening): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        $sent = $screening->remindLate($posting);

        return back()->with($sent ? 'success' : 'error', $sent ? "{$sent} membre(s) relancé(s) par e-mail." : 'Aucun membre en retard à relancer.');
    }
}
