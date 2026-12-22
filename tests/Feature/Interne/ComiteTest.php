<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\CommitteeRole;
use App\Models\AuditLog;
use App\Models\ConflictDeclaration;
use App\Models\User;
use App\Services\ScreeningService;

it('permet au RH de composer le comité : président, membres, observateurs', function () {
    $posting = avis();
    [$a, $b, $c] = [agent(), manager(), agent()];
    $this->actingAs(rh());

    $this->post("/interne/avis/{$posting->id}/comite", ['user_id' => $a->id, 'role' => 'president'])->assertSessionHas('success');
    $this->post("/interne/avis/{$posting->id}/comite", ['user_id' => $b->id, 'role' => 'membre'])->assertSessionHas('success');
    $this->post("/interne/avis/{$posting->id}/comite", ['user_id' => $c->id, 'role' => 'observateur'])->assertSessionHas('success');

    expect($posting->committeeMembers()->count())->toBe(3)
        ->and($a->fresh()->membershipFor($posting)->role)->toBe(CommitteeRole::President)
        ->and($c->fresh()->membershipFor($posting)->canScore())->toBeFalse();
    $this->get("/interne/avis/{$posting->id}/comite")->assertOk()->assertInertia(fn ($p) => $p->component('interne/avis/Comite')->has('members', 3));
});

it('refuse un doublon, un second président, un compte inactif', function () {
    $posting = avis();
    $president = membre($posting, CommitteeRole::President);
    $this->actingAs(rh());

    $this->post("/interne/avis/{$posting->id}/comite", ['user_id' => $president->id, 'role' => 'membre'])->assertSessionHasErrors('user_id');
    $this->post("/interne/avis/{$posting->id}/comite", ['user_id' => agent()->id, 'role' => 'president'])->assertSessionHas('error');
    $this->post("/interne/avis/{$posting->id}/comite", ['user_id' => User::factory()->inactive()->create()->id, 'role' => 'membre'])->assertSessionHasErrors('user_id');
    expect($posting->committeeMembers()->count())->toBe(1);
});

it('réserve la composition du comité et la grille aux RH', function () {
    $posting = avis();
    foreach ([manager(), admin(), membre($posting, CommitteeRole::President)] as $user) {
        $this->actingAs($user)->get("/interne/avis/{$posting->id}/comite")->assertForbidden();
        $this->actingAs($user)->post("/interne/avis/{$posting->id}/comite", ['user_id' => agent()->id, 'role' => 'membre'])->assertForbidden();
        $this->actingAs($user)->put("/interne/avis/{$posting->id}/grille", ['criteria' => [['label' => 'X', 'type' => 'eliminatoire']]])->assertForbidden();
    }
});

it('retire un membre, sauf s\'il a déjà noté', function () {
    [$posting] = avisAvecGrille();
    $libre = membre($posting);
    $actif = membre($posting);
    noter($actif, dossier($posting, S::EnExamen), true, 7, 4);
    $this->actingAs(rh());

    $this->delete("/interne/avis/{$posting->id}/comite/".$libre->membershipFor($posting)->id)->assertSessionHas('success');
    $this->delete("/interne/avis/{$posting->id}/comite/".$actif->membershipFor($posting)->id)->assertSessionHas('error');
    expect($posting->committeeMembers()->pluck('user_id')->all())->toBe([$actif->id]);
});

it('enregistre la grille : critères éliminatoires et critères notés avec barème, poids et consigne', function () {
    $posting = avis();

    $this->actingAs(rh())->put("/interne/avis/{$posting->id}/grille", ['criteria' => [
        ['label' => 'Diplôme requis (Bac+4)', 'type' => 'eliminatoire', 'guidance' => 'Vérifier le diplôme joint.'],
        ['label' => 'Expérience en ONG', 'type' => 'note', 'max_score' => 20, 'weight' => 3, 'guidance' => '5 points par tranche de 2 ans.'],
    ]])->assertSessionHas('success');

    $criteria = $posting->criteria()->get();
    expect($criteria)->toHaveCount(2)
        ->and($criteria[0]->type->value)->toBe('eliminatoire')
        ->and($criteria[0]->max_score)->toBeNull()
        ->and($criteria[1]->max_score)->toBe(20.0)
        ->and($criteria[1]->weight)->toBe(3.0)
        ->and($criteria[1]->guidance)->toBe('5 points par tranche de 2 ans.');
});

it('exige un barème et un poids pour un critère noté et supprime les critères retirés', function () {
    $posting = avis();
    $ancien = $posting->criteria()->create(['label' => 'Ancien', 'type' => 'note', 'max_score' => 10, 'weight' => 1]);
    $this->actingAs(rh());

    $this->put("/interne/avis/{$posting->id}/grille", ['criteria' => [['label' => 'Sans barème', 'type' => 'note']]])
        ->assertSessionHasErrors(['criteria.0.max_score', 'criteria.0.weight']);
    $this->put("/interne/avis/{$posting->id}/grille", ['criteria' => [['label' => 'Nouveau', 'type' => 'note', 'max_score' => 5, 'weight' => 1]]])->assertSessionHas('success');

    expect($posting->criteria()->pluck('label')->all())->toBe(['Nouveau'])->and($ancien->fresh())->toBeNull();
});

it('verrouille la grille dès la première note saisie', function () {
    [$posting, , $experience] = avisAvecGrille();
    expect($posting->isGridLocked())->toBeFalse();

    noter(membre($posting), dossier($posting, S::EnExamen), true, 6, 3);

    expect($posting->fresh()->isGridLocked())->toBeTrue();
    $this->actingAs(rh())->put("/interne/avis/{$posting->id}/grille", ['criteria' => [['label' => 'Changé', 'type' => 'note', 'max_score' => 50, 'weight' => 9]]])
        ->assertSessionHas('error');
    expect($experience->fresh()->label)->toBe('Expérience')->and($posting->criteria()->count())->toBe(3);
    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/comite")->assertInertia(fn ($p) => $p->where('gridLocked', true));
});

it('permet au RH de lever un conflit d\'intérêts avec un motif tracé', function () {
    [$posting] = avisAvecGrille();
    $member = membre($posting);
    $application = dossier($posting, S::EnExamen);
    app(ScreeningService::class)->declareConflicts($posting, $member, [$application->id => ['has_conflict' => true, 'comment' => 'Homonyme']]);
    $declaration = ConflictDeclaration::query()->first();

    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/conflits/{$declaration->id}/lever", [])->assertSessionHasErrors('reason');
    $this->actingAs($member)->post("/interne/avis/{$posting->id}/conflits/{$declaration->id}/lever", ['reason' => 'Erreur'])->assertForbidden();
    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/conflits/{$declaration->id}/lever", ['reason' => 'Erreur de saisie'])->assertSessionHas('success');

    expect($declaration->fresh()->has_conflict)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'conflit.levee')->count())->toBe(1);
});

it('n\'ouvre pas la synthèse de présélection aux membres du comité, même au président', function () {
    [$posting] = avisAvecGrille();
    foreach ([membre($posting), membre($posting, CommitteeRole::President), manager(), admin()] as $user) {
        $this->actingAs($user)->get("/interne/avis/{$posting->id}/preselection")->assertForbidden();
        $this->actingAs($user)->post("/interne/avis/{$posting->id}/preselection/valider", ['selected' => []])->assertForbidden();
    }
    $this->actingAs(drh())->get("/interne/avis/{$posting->id}/preselection")->assertOk();
});
