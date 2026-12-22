<?php

namespace App\Http\Controllers\Internal;

use App\Enums\CommitteeRole;
use App\Enums\CriterionType;
use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\SaveGridRequest;
use App\Models\AuditLog;
use App\Models\CommitteeMember;
use App\Models\ConflictDeclaration;
use App\Models\InterviewScore;
use App\Models\JobPosting;
use App\Models\ScreeningScore;
use App\Models\User;
use App\Services\ScreeningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Composition du comité et grille de présélection d'un avis. */
class CommitteeController extends Controller
{
    public function show(Request $request, JobPosting $posting): Response
    {
        Gate::authorize('view', $posting);

        return Inertia::render('interne/avis/Comite', [
            'posting' => JobPostingController::summary($posting),
            'members' => $posting->committeeMembers()->with('user:id,name,email,job_title')->get()->map(fn (CommitteeMember $m) => [
                'id' => $m->id, 'name' => $m->user->name, 'email' => $m->user->email, 'job_title' => $m->user->job_title,
                'role' => $m->role->value, 'role_label' => $m->role->label(),
            ]),
            'criteria' => $posting->criteria->map(fn ($c) => [
                'id' => $c->id, 'label' => $c->label, 'guidance' => $c->guidance, 'type' => $c->type->value, 'max_score' => $c->max_score, 'weight' => $c->weight,
            ]),
            'conflicts' => ConflictDeclaration::query()->where('job_posting_id', $posting->id)->where('has_conflict', true)
                ->with(['user:id,name', 'application:id,first_name,last_name,reference'])->get()->map(fn ($d) => [
                    'id' => $d->id, 'member' => $d->user->name, 'candidate' => $d->application->full_name, 'reference' => $d->application->reference,
                    'comment' => $d->comment, 'declared_at' => $d->declared_at->format('d/m/Y H:i'),
                ]),
            'gridLocked' => $posting->isGridLocked(),
            'users' => User::query()->where('is_active', true)->whereNotIn('id', $posting->committeeMembers()->select('user_id'))->orderBy('name')->get(['id', 'name', 'job_title']),
            'roles' => CommitteeRole::options(),
            'criterionTypes' => CriterionType::options(),
            'can' => ['manage' => $request->user()->can('manage', $posting)],
        ]);
    }

    public function storeMember(Request $request, JobPosting $posting): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('is_active', true), Rule::unique('committee_members')->where('job_posting_id', $posting->id)],
            'role' => ['required', Rule::enum(CommitteeRole::class)],
        ], ['user_id.unique' => 'Cette personne siège déjà au comité.']);

        if ($data['role'] === CommitteeRole::President->value && $posting->committeeMembers()->where('role', CommitteeRole::President)->exists()) {
            throw new BusinessRuleException('Le comité a déjà un président.');
        }
        $newMember = User::query()->findOrFail($data['user_id']);
        if ($newMember->isDrh() && $data['role'] !== CommitteeRole::Observateur->value && ! $this->anotherDrhIsFree($posting, $newMember)) {
            throw new BusinessRuleException('Un évaluateur ne peut pas valider le rapport final, et aucun autre DRH n\'est disponible pour cet avis. Ajoutez cette personne comme observateur.');
        }
        $member = $posting->committeeMembers()->create($data);
        AuditLog::record('comite.ajout', $posting, "{$member->user->name} ajouté au comité de {$posting->reference} ({$member->role->label()})");

        // Un RH qui s'ajoute comme évaluateur perd la gestion de l'avis : cette page ne lui est plus ouverte.
        return $request->user()->fresh()->can('view', $posting)
            ? back()->with('success', 'Membre ajouté au comité.')
            : redirect()->route('avis.index')->with('success', "Vous évaluez désormais les candidats de {$posting->reference} : un autre RH en assure la gestion.");
    }

    private function anotherDrhIsFree(JobPosting $posting, User $except): bool
    {
        return User::query()->where('role', Role::Drh)->where('is_active', true)->whereKeyNot($except->id)->get()
            ->contains(fn (User $drh) => $drh->handles($posting));
    }

    public function destroyMember(JobPosting $posting, CommitteeMember $member): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        abort_unless($member->job_posting_id === $posting->id, 404);

        $hasScored = fn (string $scores) => $scores::query()->where('user_id', $member->user_id)->whereIn('application_id', $posting->applications()->select('id'))->exists();
        if ($hasScored(ScreeningScore::class) || $hasScored(InterviewScore::class)) {
            throw new BusinessRuleException('Ce membre a déjà saisi des notes : il ne peut plus être retiré du comité.');
        }
        AuditLog::record('comite.retrait', $posting, "{$member->user->name} retiré du comité de {$posting->reference}");
        $member->delete();

        return back()->with('success', 'Membre retiré du comité.');
    }

    /** La grille n'est modifiable que tant qu'aucune note n'a été saisie. */
    public function saveGrid(SaveGridRequest $request, JobPosting $posting): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        if ($posting->isGridLocked()) {
            throw new BusinessRuleException('La grille est verrouillée : des notes ont déjà été saisies.');
        }

        $kept = [];
        foreach (array_values($request->validated('criteria')) as $position => $c) {
            $noted = $c['type'] === CriterionType::Note->value;
            $attributes = [
                'label' => $c['label'], 'guidance' => $c['guidance'] ?? null, 'type' => $c['type'], 'position' => $position,
                'max_score' => $noted ? $c['max_score'] : null, 'weight' => $noted ? $c['weight'] : 1,
            ];
            $criterion = isset($c['id']) ? $posting->criteria()->whereKey($c['id'])->first() : null;
            $criterion ? $criterion->update($attributes) : $criterion = $posting->criteria()->create($attributes);
            $kept[] = $criterion->id;
        }
        $posting->criteria()->whereNotIn('id', $kept)->delete();
        AuditLog::record('grille.modification', $posting, "Grille de présélection de {$posting->reference} enregistrée (".count($kept).' critères)');

        return back()->with('success', 'Grille de présélection enregistrée.');
    }

    public function liftConflict(Request $request, JobPosting $posting, ConflictDeclaration $declaration, ScreeningService $screening): RedirectResponse
    {
        Gate::authorize('manage', $posting);
        abort_unless($declaration->job_posting_id === $posting->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $screening->liftConflict($declaration, $request->user(), $data['reason']);

        return back()->with('success', 'Conflit d\'intérêts levé. Le membre peut de nouveau noter ce candidat.');
    }
}
