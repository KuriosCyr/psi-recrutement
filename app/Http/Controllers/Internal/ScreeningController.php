<?php

namespace App\Http\Controllers\Internal;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\JobPosting;
use App\Services\ApplicationStateMachine;
use App\Services\Scoring\PostingScoreService;
use App\Services\ScreeningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
    public function validateShortlist(Request $request, JobPosting $posting, ApplicationStateMachine $machine): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        $data = $request->validate([
            'selected' => ['nullable', 'array'], 'selected.*' => ['integer'],
            'rejected' => ['nullable', 'array'], 'rejected.*' => ['integer'],
            'reason' => ['required_with:rejected', 'nullable', 'string', 'max:500'],
        ]);
        $selected = $data['selected'] ?? [];
        $rejected = array_diff($data['rejected'] ?? [], $selected);

        DB::transaction(function () use ($posting, $machine, $request, $selected, $rejected, $data) {
            $applications = $posting->applications()->where('status', ApplicationStatus::EnExamen)->whereIn('id', [...$selected, ...$rejected])->get();
            foreach ($applications as $application) {
                $application->setRelation('posting', $posting);
                in_array($application->id, $selected, true)
                    ? $machine->transition($application, ApplicationStatus::Preselectionne, $request->user(), 'Présélection validée par le RH')
                    : $machine->transition($application, ApplicationStatus::Ecarte, $request->user(), $data['reason']);
            }
        });

        return back()->with('success', count($selected).' dossier(s) présélectionné(s), '.count($rejected).' écarté(s).');
    }

    public function remind(JobPosting $posting, ScreeningService $screening): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        $sent = $screening->remindLate($posting);

        return back()->with($sent ? 'success' : 'error', $sent ? "{$sent} membre(s) relancé(s) par e-mail." : 'Aucun membre en retard à relancer.');
    }
}
