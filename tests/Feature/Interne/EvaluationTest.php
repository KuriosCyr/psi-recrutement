<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\CommitteeRole;
use App\Enums\PostingStatus;
use App\Mail\TemplateMail;
use App\Models\AuditLog;
use App\Models\ConflictDeclaration;
use App\Models\ScreeningScore;
use App\Models\Setting;
use App\Services\ScreeningService;
use Illuminate\Support\Facades\Mail;

function notes(array $criteria, bool $diplome, float $experience, float $motivation, string $comment = ''): array
{
    return ['scores' => [
        $criteria[0]->id => ['passed' => $diplome, 'comment' => $comment],
        $criteria[1]->id => ['score' => $experience],
        $criteria[2]->id => ['score' => $motivation],
    ]];
}

it('ne donne accès qu\'aux avis où le membre siège', function () {
    [$posting] = avisAvecGrille();
    [$autre] = avisAvecGrille();
    $member = membre($posting);
    $application = dossier($autre, S::EnExamen);

    $this->actingAs($member)->get('/interne/evaluations')->assertOk()->assertInertia(fn ($p) => $p->has('postings', 1)->where('postings.0.id', $posting->id));
    $this->actingAs($member)->get("/interne/avis/{$posting->id}/evaluation")->assertOk();
    $this->actingAs($member)->get("/interne/avis/{$autre->id}/evaluation")->assertForbidden();
    $this->actingAs($member)->get("/interne/evaluation/{$application->id}")->assertForbidden();
    $this->actingAs($member)->post("/interne/evaluation/{$application->id}", ['scores' => []])->assertForbidden();
    $this->actingAs($member)->post("/interne/avis/{$autre->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => false]]])->assertForbidden();
});

it('n\'ouvre pas l\'espace d\'évaluation à un RH qui ne siège pas au comité', function () {
    [$posting] = avisAvecGrille();
    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/evaluation")->assertForbidden();
});

it('exige la déclaration de conflit d\'intérêts avant toute note', function () {
    [$posting, $d, $e, $m] = avisAvecGrille();
    $member = membre($posting);
    $application = dossier($posting, S::EnExamen);

    $this->actingAs($member)->get("/interne/evaluation/{$application->id}")->assertRedirect("/interne/avis/{$posting->id}/evaluation");
    $this->actingAs($member)->post("/interne/evaluation/{$application->id}", notes([$d, $e, $m], true, 8, 4))->assertSessionHas('error');
    expect(ScreeningScore::query()->count())->toBe(0);
});

it('enregistre les déclarations, horodatées, pour chaque candidat', function () {
    [$posting] = avisAvecGrille();
    $member = membre($posting);
    [$a, $b] = [dossier($posting, S::EnExamen), dossier($posting, S::EnExamen)];

    $this->actingAs($member)->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [
        $a->id => ['has_conflict' => false], $b->id => ['has_conflict' => true, 'comment' => 'Ancien collègue'],
    ]])->assertSessionHas('success');

    $declarations = ConflictDeclaration::query()->where('user_id', $member->id)->get()->keyBy('application_id');
    expect($declarations)->toHaveCount(2)
        ->and($declarations[$a->id]->has_conflict)->toBeFalse()
        ->and($declarations[$b->id]->has_conflict)->toBeTrue()
        ->and($declarations[$b->id]->comment)->toBe('Ancien collègue')
        ->and($declarations[$b->id]->declared_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'conflit.declaration')->where('subject_id', $b->id)->count())->toBe(1);
});

it('interdit de noter ou d\'ouvrir le dossier d\'un candidat en conflit d\'intérêts', function () {
    [$posting, $d, $e, $m] = avisAvecGrille();
    $member = membre($posting);
    $application = dossier($posting, S::EnExamen);
    $this->actingAs($member)->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => true]]]);

    $this->get("/interne/evaluation/{$application->id}")->assertForbidden();
    $this->post("/interne/evaluation/{$application->id}", notes([$d, $e, $m], true, 9, 5))->assertSessionHas('error');
    expect(ScreeningScore::query()->count())->toBe(0);
});

it('retire les notes déjà saisies quand un conflit est déclaré après coup, et le trace', function () {
    [$posting] = avisAvecGrille();
    $member = membre($posting);
    $application = dossier($posting, S::EnExamen);
    noter($member, $application, true, 8, 4);
    expect(ScreeningScore::query()->count())->toBe(3);

    $this->actingAs($member)->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => true, 'comment' => 'Cousin']]]);

    expect(ScreeningScore::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'conflit.declaration')->first()->properties['notes_retirees'])->toBe(3);
});

it('ne laisse pas un membre lever lui-même son conflit d\'intérêts', function () {
    [$posting] = avisAvecGrille();
    $member = membre($posting);
    $application = dossier($posting, S::EnExamen);
    $this->actingAs($member)->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => true]]]);

    $this->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => false]]])->assertSessionHas('error');
    expect(ConflictDeclaration::query()->first()->has_conflict)->toBeTrue();
});

it('enregistre les notes d\'un membre et permet de les corriger tant que la présélection est ouverte', function () {
    [$posting, $d, $e, $m] = avisAvecGrille();
    $member = membre($posting);
    $application = dossier($posting, S::EnExamen);
    $this->actingAs($member)->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => false]]]);

    $this->post("/interne/evaluation/{$application->id}", notes([$d, $e, $m], true, 7.5, 4, 'Diplôme conforme'))->assertSessionHas('success');
    $this->post("/interne/evaluation/{$application->id}", notes([$d, $e, $m], true, 8, 4))->assertSessionHas('success');

    $scores = ScreeningScore::query()->where('user_id', $member->id)->get()->keyBy('screening_criterion_id');
    expect($scores)->toHaveCount(3)
        ->and($scores[$d->id]->passed)->toBeTrue()
        ->and($scores[$e->id]->score)->toBe(8.0)
        ->and($scores[$m->id]->score)->toBe(4.0);
});

it('refuse une note hors barème, négative ou une grille incomplète', function () {
    [$posting, $d, $e, $m] = avisAvecGrille();
    $member = membre($posting);
    $application = dossier($posting, S::EnExamen);
    $this->actingAs($member)->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => false]]]);

    $this->post("/interne/evaluation/{$application->id}", notes([$d, $e, $m], true, 11, -1))->assertSessionHasErrors(["scores.{$e->id}.score", "scores.{$m->id}.score"]);
    $this->post("/interne/evaluation/{$application->id}", ['scores' => [$e->id => ['score' => 5]]])->assertSessionHasErrors(["scores.{$d->id}.passed", "scores.{$m->id}.score"]);
    expect(ScreeningScore::query()->count())->toBe(0);
});

it('ne laisse pas noter un observateur', function () {
    [$posting, $d, $e, $m] = avisAvecGrille();
    $observer = membre($posting, CommitteeRole::Observateur);
    $application = dossier($posting, S::EnExamen);

    $this->actingAs($observer)->get("/interne/evaluation/{$application->id}")->assertOk()->assertInertia(fn ($p) => $p->where('canScore', false));
    $this->actingAs($observer)->post("/interne/evaluation/{$application->id}", notes([$d, $e, $m], true, 5, 5))->assertForbidden();
    $this->actingAs($observer)->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => false]]])->assertForbidden();
});

it('ferme la notation hors de l\'étape de présélection et pour un dossier déjà traité', function () {
    [$cloture, $d, $e, $m] = avisAvecGrille(PostingStatus::Epreuves);
    $member = membre($cloture);
    $application = dossier($cloture, S::EnExamen);
    ConflictDeclaration::query()->create(['job_posting_id' => $cloture->id, 'user_id' => $member->id, 'application_id' => $application->id, 'has_conflict' => false, 'declared_at' => now()]);
    $this->actingAs($member)->post("/interne/evaluation/{$application->id}", notes([$d, $e, $m], true, 5, 5))->assertSessionHas('error');

    [$ouvert, $d2, $e2, $m2] = avisAvecGrille();
    $member2 = membre($ouvert);
    $traite = dossier($ouvert, S::Preselectionne);
    ConflictDeclaration::query()->create(['job_posting_id' => $ouvert->id, 'user_id' => $member2->id, 'application_id' => $traite->id, 'has_conflict' => false, 'declared_at' => now()]);
    $this->actingAs($member2)->post("/interne/evaluation/{$traite->id}", notes([$d2, $e2, $m2], true, 5, 5))->assertSessionHas('error');

    expect(ScreeningScore::query()->count())->toBe(0);
});

it('évaluation à l\'aveugle : un membre ne voit jamais les notes ni les commentaires d\'un autre', function () {
    [$posting, $d, $e, $m] = avisAvecGrille();
    [$alice, $bob] = [membre($posting), membre($posting)];
    $application = dossier($posting, S::EnExamen);
    noter($alice, $application, false, 9.5, 1.5);
    noter($bob, $application, true, 3, 4);
    ScreeningScore::query()->where('user_id', $alice->id)->update(['comment' => 'SECRET-ALICE']);

    $page = $this->actingAs($bob)->get("/interne/evaluation/{$application->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('criteria.1.score', 3)->where('criteria.2.score', 4)->where('criteria.0.passed', true));
    $liste = $this->actingAs($bob)->get("/interne/avis/{$posting->id}/evaluation")->assertOk();
    $index = $this->actingAs($bob)->get('/interne/evaluations')->assertOk();

    foreach ([$page, $liste, $index] as $response) {
        expect($response->getContent())->not->toContain('SECRET-ALICE')->not->toContain('9.5')->not->toContain($alice->name);
    }

    // Dans les deux sens : une page qui chargerait les notes de tous afficherait celles du dernier membre à la place des siennes.
    $this->actingAs($alice)->get("/interne/evaluation/{$application->id}")
        ->assertInertia(fn ($p) => $p->where('criteria.0.passed', false)->where('criteria.1.score', 9.5)->where('criteria.2.score', 1.5));
});

it('montre au RH l\'ensemble des notes, la note sur 100, le verdict et les écarts importants', function () {
    [$posting, $d, $e, $m] = avisAvecGrille();
    [$alice, $bob] = [membre($posting), membre($posting)];
    $application = dossier($posting, S::EnExamen);
    noter($alice, $application, true, 9, 5);   // expérience 9/10
    noter($bob, $application, true, 5, 4);     // expérience 5/10 → écart 40 % ; motivation écart 20 %

    // Expérience : moyenne 7/10 → 0,7 × 2 ; motivation : moyenne 4,5/5 → 0,9 × 1 ; (1,4 + 0,9) ÷ 3 × 100 = 76,67
    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/preselection")->assertOk()
        ->assertInertia(fn ($p) => $p->component('interne/avis/Preselection')
            ->where('rows.0.score', 76.67)
            ->where('rows.0.verdict', 'conforme')
            ->where('rows.0.suggestion', 'preselectionner')
            ->where('rows.0.discrepancy', true)
            ->where("rows.0.criteria.{$e->id}.discrepancy", true)
            ->where("rows.0.criteria.{$e->id}.spread", 40)
            ->where("rows.0.criteria.{$m->id}.discrepancy", false)
            ->where("rows.0.criteria.{$e->id}.values.{$alice->id}", 9)
            ->where("rows.0.criteria.{$e->id}.values.{$bob->id}", 5)
            ->where('rows.0.evaluators', 2));
});

it('propose d\'écarter sous le seuil ou à la majorité de « non », et signale les égalités', function () {
    [$posting] = avisAvecGrille();
    [$alice, $bob] = [membre($posting), membre($posting)];
    $faible = dossier($posting, S::EnExamen, ['last_name' => 'Aaa']);
    $elimine = dossier($posting, S::EnExamen, ['last_name' => 'Bbb']);
    $egalite = dossier($posting, S::EnExamen, ['last_name' => 'Ccc']);
    $incomplet = dossier($posting, S::EnExamen, ['last_name' => 'Ddd']);
    noter($alice, $faible, true, 4, 2);
    noter($bob, $faible, true, 5, 3);
    noter($alice, $elimine, false, 10, 5);
    noter($bob, $elimine, false, 10, 5);
    noter($alice, $egalite, true, 9, 5);
    noter($bob, $egalite, false, 9, 5);

    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/preselection")->assertInertia(fn ($p) => $p
        ->where('rows.0.suggestion', 'ecarter')->where('rows.0.score', 46.67)
        ->where('rows.1.suggestion', 'ecarter')->where('rows.1.verdict', 'ecarte')->where('rows.1.score', 100)
        ->where('rows.2.suggestion', 'arbitrage')->where('rows.2.verdict', 'arbitrage')
        ->where('rows.3.suggestion', 'incomplet')->where('rows.3.score', null));
});

it('ne compte pas les notes d\'un membre en conflit d\'intérêts', function () {
    [$posting] = avisAvecGrille();
    [$alice, $bob] = [membre($posting), membre($posting)];
    $application = dossier($posting, S::EnExamen);
    noter($alice, $application, true, 10, 5);
    noter($bob, $application, true, 2, 1);
    // Conflit découvert après coup et enregistré directement (les notes de Bob existent encore en base).
    ConflictDeclaration::query()->where('user_id', $bob->id)->update(['has_conflict' => true]);

    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/preselection")
        ->assertInertia(fn ($p) => $p->where('rows.0.score', 100)->where('rows.0.conflicts', 1)->where('rows.0.evaluators', 1));
});

it('suit l\'avancement de chaque membre : notés, en retard, conflits', function () {
    [$posting] = avisAvecGrille();
    [$alice, $bob] = [membre($posting), membre($posting)];
    membre($posting, CommitteeRole::Observateur);
    $apps = [dossier($posting, S::EnExamen), dossier($posting, S::EnExamen), dossier($posting, S::EnExamen)];
    noter($alice, $apps[0], true, 5, 5);
    noter($alice, $apps[1], true, 5, 5);
    noter($alice, $apps[2], true, 5, 5);
    noter($bob, $apps[0], true, 5, 5);
    app(ScreeningService::class)->declareConflicts($posting, $bob, [$apps[1]->id => ['has_conflict' => true]]);

    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/preselection")->assertInertia(fn ($p) => $p->has('progress', 2)
        ->where('progress.0.done', 3)->where('progress.0.pending', 0)
        ->where('progress.1.done', 1)->where('progress.1.conflicts', 1)->where('progress.1.pending', 1)->where('progress.1.undeclared', 1));
});

it('garde l\'avancement du comité une fois la présélection close', function () {
    [$posting] = avisAvecGrille();
    $alice = membre($posting);
    $apps = [dossier($posting, S::EnExamen), dossier($posting, S::EnExamen)];
    noter($alice, $apps[0], true, 5, 5);
    noter($alice, $apps[1], true, 5, 5);

    // Fin de la présélection : les dossiers ne sont plus « en examen ».
    $apps[0]->forceFill(['status' => S::Preselectionne])->save();
    $apps[1]->forceFill(['status' => S::Ecarte])->save();
    $posting->forceFill(['status' => PostingStatus::Epreuves])->save();

    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/preselection")->assertInertia(fn ($p) => $p
        ->where('progress.0.total', 2)->where('progress.0.done', 2)->where('progress.0.pending', 0));
});

it('relance par e-mail uniquement les membres en retard', function () {
    Mail::fake();
    [$posting] = avisAvecGrille();
    [$ajour, $retard] = [membre($posting), membre($posting)];
    $application = dossier($posting, S::EnExamen);
    noter($ajour, $application, true, 5, 5);

    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/preselection/relances")->assertSessionHas('success');

    Mail::assertQueued(TemplateMail::class, 1);
    Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'relance_evaluateur' && $mail->hasTo($retard->email) && $mail->data['restant'] === 1);
    expect($retard->membershipFor($posting)->fresh()->last_reminded_at)->not->toBeNull();
});

it('relance automatiquement après le délai paramétré, pas avant', function () {
    Mail::fake();
    Setting::put('delai_relance_jours', 3);
    [$posting] = avisAvecGrille();
    $member = membre($posting);
    dossier($posting, S::EnExamen);

    $this->artisan('recrutement:relancer-evaluateurs')->assertSuccessful();
    Mail::assertNothingQueued();

    $this->travel(4)->days();
    $this->artisan('recrutement:relancer-evaluateurs')->assertSuccessful();
    $this->artisan('recrutement:relancer-evaluateurs')->assertSuccessful();
    Mail::assertQueued(TemplateMail::class, 1);
});

it('applique la présélection seulement après validation humaine, dossier par dossier', function () {
    [$posting] = avisAvecGrille();
    [$retenu, $ecarte, $attente] = [dossier($posting, S::EnExamen), dossier($posting, S::EnExamen), dossier($posting, S::EnExamen)];
    $membre = membre($posting);
    noter($membre, $retenu, true, 9, 5);
    noter($membre, $ecarte, true, 2, 1);
    $rh = rh();
    $this->actingAs($rh);

    $this->post("/interne/avis/{$posting->id}/preselection/valider", ['selected' => [$retenu->id], 'rejected' => [$ecarte->id]])->assertSessionHasErrors('reason');
    expect($retenu->fresh()->status)->toBe(S::EnExamen);

    $this->post("/interne/avis/{$posting->id}/preselection/valider", ['selected' => [$retenu->id], 'rejected' => [$ecarte->id], 'reason' => 'Note inférieure au seuil'])
        ->assertSessionHas('success');

    expect($retenu->fresh()->status)->toBe(S::Preselectionne)
        ->and($ecarte->fresh()->status)->toBe(S::Ecarte)
        ->and($ecarte->statusLogs()->first()->reason)->toBe('Note inférieure au seuil')
        ->and($ecarte->statusLogs()->first()->user_id)->toBe($rh->id)
        ->and($attente->fresh()->status)->toBe(S::EnExamen);
});

it('ne propose rien tant que tous les évaluateurs attendus n\'ont pas noté', function () {
    [$posting] = avisAvecGrille();
    [$alice, $bob] = [membre($posting), membre($posting)];
    membre($posting, CommitteeRole::Observateur);
    $application = dossier($posting, S::EnExamen);
    noter($alice, $application, true, 10, 5);

    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/preselection")
        ->assertInertia(fn ($p) => $p->where('rows.0.suggestion', 'incomplet')->where('rows.0.score', 100)->where('rows.0.evaluators', 1)->where('rows.0.expected', 2));

    noter($bob, $application, true, 10, 5);
    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/preselection")
        ->assertInertia(fn ($p) => $p->where('rows.0.suggestion', 'preselectionner')->where('rows.0.expected', 2));
});
