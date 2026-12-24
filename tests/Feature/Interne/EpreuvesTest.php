<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\CommitteeRole;
use App\Enums\PostingStatus;
use App\Enums\TestType;
use App\Mail\TemplateMail;
use App\Models\ConflictDeclaration;
use App\Models\InterviewScore;
use App\Models\Test;
use App\Models\TestParticipation;
use App\Services\TestService;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

function epreuveValide(array $overrides = []): array
{
    return array_merge([
        'type' => 'ecrit', 'title' => 'Test écrit de comptabilité', 'scheduled_at' => now()->addDays(7)->format('Y-m-d 09:00'),
        'location' => 'Siège PSI Bénin, Cotonou', 'max_score' => 20, 'weight' => 2, 'eliminatory_threshold' => 8,
    ], $overrides);
}

/** Entretien avec grille (2 questions /5) et un candidat convoqué. */
function entretienAvecGrille(): array
{
    $posting = avis(PostingStatus::Epreuves);
    $test = Test::factory()->type(TestType::Entretien)->create(['job_posting_id' => $posting->id, 'max_score' => 20]);
    $q1 = $test->interviewQuestions()->create(['label' => 'Motivation', 'max_score' => 5, 'position' => 0]);
    $q2 = $test->interviewQuestions()->create(['label' => 'Cas pratique', 'max_score' => 5, 'position' => 1]);
    $application = dossier($posting, S::Convoque);
    TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $application->id, 'convoked_at' => now()]);

    return [$posting, $test, $application, $q1, $q2];
}

function sansConflit($user, $application): void
{
    ConflictDeclaration::query()->create(['job_posting_id' => $application->job_posting_id, 'user_id' => $user->id, 'application_id' => $application->id, 'has_conflict' => false, 'declared_at' => now()]);
}

it('permet au RH de définir une épreuve avec date, lieu, barème, poids et seuil', function () {
    $posting = avis(PostingStatus::Preselection);

    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/epreuves", epreuveValide())->assertRedirect();

    $test = $posting->tests()->first();
    expect($test->type)->toBe(TestType::Ecrit)->and($test->max_score)->toBe(20.0)->and($test->weight)->toBe(2.0)
        ->and($test->eliminatory_threshold)->toBe(8.0)->and($test->scheduled_at)->not->toBeNull();
    $this->get("/interne/avis/{$posting->id}/epreuves")->assertOk()->assertInertia(fn ($p) => $p->has('tests', 1));
});

it('valide une épreuve : seuil inférieur au barème, durée pour un QCM, lien visio correct', function () {
    $posting = avis();
    $this->actingAs(rh());

    $this->post("/interne/avis/{$posting->id}/epreuves", epreuveValide(['eliminatory_threshold' => 25]))->assertSessionHasErrors('eliminatory_threshold');
    $this->post("/interne/avis/{$posting->id}/epreuves", epreuveValide(['type' => 'qcm']))->assertSessionHasErrors('duration_minutes');
    $this->post("/interne/avis/{$posting->id}/epreuves", epreuveValide(['visio_link' => 'pas-un-lien', 'max_score' => 0]))->assertSessionHasErrors(['visio_link', 'max_score']);
});

it('réserve la gestion des épreuves aux RH', function () {
    $posting = avis(PostingStatus::Epreuves);
    $test = Test::factory()->create(['job_posting_id' => $posting->id]);

    foreach ([manager(), admin(), membre($posting, CommitteeRole::President)] as $user) {
        $this->actingAs($user)->post("/interne/avis/{$posting->id}/epreuves", epreuveValide())->assertForbidden();
        $this->actingAs($user)->get("/interne/epreuves/{$test->id}")->assertForbidden();
        $this->actingAs($user)->put("/interne/epreuves/{$test->id}/notes", ['results' => []])->assertForbidden();
        $this->actingAs($user)->post("/interne/epreuves/{$test->id}/convocations", ['ids' => [1]])->assertForbidden();
        $this->actingAs($user)->get("/interne/epreuves/{$test->id}/emargement")->assertForbidden();
    }
});

it('convoque les présélectionnés par e-mail et les passe au statut « convoqué »', function () {
    $posting = avis(PostingStatus::Epreuves);
    $test = Test::factory()->create(['job_posting_id' => $posting->id, 'title' => 'Test écrit', 'instructions' => 'Apportez une calculatrice.']);
    $a = dossier($posting, S::Preselectionne, ['first_name' => 'Afi']);
    $ecarte = dossier($posting, S::Ecarte);

    $this->actingAs(rh())->post("/interne/epreuves/{$test->id}/convocations", ['ids' => [$a->id, $ecarte->id]])->assertSessionHas('success');

    $participation = TestParticipation::query()->where('application_id', $a->id)->first();
    expect($a->fresh()->status)->toBe(S::Convoque)
        ->and($participation->convoked_at)->not->toBeNull()
        ->and($ecarte->fresh()->status)->toBe(S::Ecarte)
        ->and(TestParticipation::query()->count())->toBe(1);
    Mail::assertQueued(TemplateMail::class, 1);
    Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'convocation' && $mail->hasTo($a->email)
        && $mail->data['prenom'] === 'Afi' && $mail->data['epreuve'] === 'Test écrit' && str_contains($mail->data['consignes'], 'calculatrice')
        && str_contains($mail->data['lieu'], 'Siège PSI'));
});

it('n\'envoie pas deux fois la même convocation', function () {
    $posting = avis(PostingStatus::Epreuves);
    $test = Test::factory()->create(['job_posting_id' => $posting->id]);
    $a = dossier($posting, S::Preselectionne);
    $this->actingAs(rh());

    $this->post("/interne/epreuves/{$test->id}/convocations", ['ids' => [$a->id]]);
    $this->post("/interne/epreuves/{$test->id}/convocations", ['ids' => [$a->id]])->assertSessionHas('error');

    Mail::assertQueued(TemplateMail::class, 1);
});

it('refuse de convoquer hors de l\'étape « Épreuves » ou sans date', function () {
    $tot = Test::factory()->create(['job_posting_id' => avis(PostingStatus::Preselection)->id]);
    $sansDate = Test::factory()->create(['job_posting_id' => avis(PostingStatus::Epreuves)->id, 'scheduled_at' => null]);
    $a = dossier($tot->posting, S::Preselectionne);
    $b = dossier($sansDate->posting, S::Preselectionne);
    $this->actingAs(rh());

    $this->post("/interne/epreuves/{$tot->id}/convocations", ['ids' => [$a->id]])->assertSessionHas('error');
    $this->post("/interne/epreuves/{$sansDate->id}/convocations", ['ids' => [$b->id]])->assertSessionHas('error');
    expect($a->fresh()->status)->toBe(S::Preselectionne);
    Mail::assertNothingQueued();
});

it('envoie un rappel la veille de l\'épreuve, une seule fois, aux seuls convoqués', function () {
    $posting = avis(PostingStatus::Epreuves);
    $demain = Test::factory()->create(['job_posting_id' => $posting->id, 'scheduled_at' => now()->addDay()->setTime(9, 0)]);
    $plusTard = Test::factory()->create(['job_posting_id' => $posting->id, 'scheduled_at' => now()->addDays(4)]);
    $convoque = dossier($posting, S::Convoque);
    $desiste = dossier($posting, S::Desiste);
    foreach ([[$demain, $convoque], [$demain, $desiste], [$plusTard, $convoque]] as [$test, $app]) {
        TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $app->id, 'convoked_at' => now()]);
    }

    $this->artisan('recrutement:rappels-convocations')->assertSuccessful();
    $this->artisan('recrutement:rappels-convocations')->assertSuccessful();

    Mail::assertQueued(TemplateMail::class, 1);
    Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'rappel_convocation' && $mail->hasTo($convoque->email));
});

it('produit la liste d\'émargement en PDF', function () {
    $posting = avis(PostingStatus::Epreuves);
    $test = Test::factory()->create(['job_posting_id' => $posting->id]);
    TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => dossier($posting, S::Convoque)->id, 'convoked_at' => now()]);

    $response = $this->actingAs(rh())->get("/interne/epreuves/{$test->id}/emargement")->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF-');
});

it('saisit en masse les notes d\'une épreuve et gère les absences', function () {
    $posting = avis(PostingStatus::Epreuves);
    $test = Test::factory()->create(['job_posting_id' => $posting->id, 'max_score' => 20, 'eliminatory_threshold' => 10]);
    [$a, $b, $c] = [dossier($posting, S::Convoque, ['last_name' => 'Aaa']), dossier($posting, S::Convoque, ['last_name' => 'Bbb']), dossier($posting, S::Convoque, ['last_name' => 'Ccc'])];
    foreach ([$a, $b, $c] as $app) {
        TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $app->id, 'convoked_at' => now()]);
    }
    $rh = rh();

    $this->actingAs($rh)->put("/interne/epreuves/{$test->id}/notes", ['results' => [
        $a->id => ['score' => 15.5, 'absent' => false, 'comment' => 'Très bon'],
        $b->id => ['score' => 7, 'absent' => false],
        $c->id => ['score' => 12, 'absent' => true],
    ]])->assertSessionHas('success');

    $p = TestParticipation::query()->get()->keyBy('application_id');
    expect($p[$a->id]->score)->toBe(15.5)->and($p[$a->id]->comment)->toBe('Très bon')->and($p[$a->id]->entered_by)->toBe($rh->id)
        ->and($p[$b->id]->score)->toBe(7.0)
        ->and($p[$c->id]->absent)->toBeTrue()->and($p[$c->id]->score)->toBeNull();
    $this->get("/interne/epreuves/{$test->id}")->assertInertia(fn ($page) => $page
        ->where('participants.0.below_threshold', false)->where('participants.1.below_threshold', true)->where('participants.2.below_threshold', true));
});

it('refuse une note au-dessus du barème et la saisie hors des étapes prévues', function () {
    $posting = avis(PostingStatus::Epreuves);
    $test = Test::factory()->create(['job_posting_id' => $posting->id, 'max_score' => 20]);
    $a = dossier($posting, S::Convoque);
    TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $a->id, 'convoked_at' => now()]);
    $this->actingAs(rh());

    $this->put("/interne/epreuves/{$test->id}/notes", ['results' => [$a->id => ['score' => 21]]])->assertSessionHasErrors("results.{$a->id}.score");
    $posting->update(['status' => PostingStatus::Preselection]);
    $this->put("/interne/epreuves/{$test->id}/notes", ['results' => [$a->id => ['score' => 12]]])->assertSessionHas('error');
    expect(TestParticipation::query()->first()->score)->toBeNull();
});

it('empêche de supprimer une épreuve qui a des candidats convoqués', function () {
    $posting = avis(PostingStatus::Epreuves);
    $vide = Test::factory()->create(['job_posting_id' => $posting->id]);
    $utilisee = Test::factory()->create(['job_posting_id' => $posting->id]);
    TestParticipation::query()->create(['test_id' => $utilisee->id, 'application_id' => dossier($posting, S::Convoque)->id, 'convoked_at' => now()]);
    $this->actingAs(rh());

    $this->delete("/interne/epreuves/{$vide->id}")->assertRedirect();
    $this->delete("/interne/epreuves/{$utilisee->id}")->assertSessionHas('error');
    expect(Test::query()->pluck('id')->all())->toBe([$utilisee->id]);
});

it('enregistre la grille d\'entretien et la verrouille après la première note', function () {
    [$posting, $test, $application, $q1] = entretienAvecGrille();
    $this->actingAs(rh())->put("/interne/epreuves/{$test->id}/questions", ['questions' => [
        ['id' => $q1->id, 'label' => 'Motivation et connaissance de PSI', 'max_score' => 10], ['label' => 'Mise en situation', 'max_score' => 10],
    ]])->assertSessionHas('success');
    expect($test->interviewQuestions()->pluck('label')->all())->toBe(['Motivation et connaissance de PSI', 'Mise en situation']);

    $member = membre($posting);
    sansConflit($member, $application);
    app(TestService::class)->saveInterviewScores($test->fresh(), $application, $member, $test->interviewQuestions()->pluck('id')->mapWithKeys(fn ($id) => [$id => ['score' => 5]])->all());

    $this->actingAs(rh())->put("/interne/epreuves/{$test->id}/questions", ['questions' => [['label' => 'Autre', 'max_score' => 5]]])->assertSessionHas('error');
    expect($test->interviewQuestions()->count())->toBe(2);
});

it('calcule la note d\'entretien : moyenne des membres ramenée au barème de l\'épreuve', function () {
    [$posting, $test, $application, $q1, $q2] = entretienAvecGrille();
    [$alice, $bob] = [membre($posting), membre($posting)];
    sansConflit($alice, $application);
    sansConflit($bob, $application);

    // Alice : 4 + 5 = 9/10. Bob : 3 + 4 = 7/10. Moyenne 8/10 → 16/20.
    $this->actingAs($alice)->post("/interne/epreuves/{$test->id}/entretien/{$application->id}", ['scores' => [$q1->id => ['score' => 4], $q2->id => ['score' => 5, 'comment' => 'Excellent']]])->assertSessionHas('success');
    expect(TestParticipation::query()->first()->score)->toBe(18.0);
    $this->actingAs($bob)->post("/interne/epreuves/{$test->id}/entretien/{$application->id}", ['scores' => [$q1->id => ['score' => 3], $q2->id => ['score' => 4]]])->assertSessionHas('success');

    expect(TestParticipation::query()->first()->score)->toBe(16.0)->and(InterviewScore::query()->count())->toBe(4);
});

it('applique à l\'entretien la déclaration de conflit, la convocation et le barème des questions', function () {
    [$posting, $test, $application, $q1, $q2] = entretienAvecGrille();
    $member = membre($posting);
    $valid = ['scores' => [$q1->id => ['score' => 4], $q2->id => ['score' => 4]]];
    $this->actingAs($member);

    $this->post("/interne/epreuves/{$test->id}/entretien/{$application->id}", $valid)->assertSessionHas('error');          // pas de déclaration
    sansConflit($member, $application);
    $this->post("/interne/epreuves/{$test->id}/entretien/{$application->id}", ['scores' => [$q1->id => ['score' => 6], $q2->id => ['score' => '']]])
        ->assertSessionHasErrors(["scores.{$q1->id}.score", "scores.{$q2->id}.score"]);
    $nonConvoque = dossier($posting, S::Preselectionne);
    sansConflit($member, $nonConvoque);
    $this->post("/interne/epreuves/{$test->id}/entretien/{$nonConvoque->id}", $valid)->assertSessionHas('error');
    ConflictDeclaration::query()->where('application_id', $application->id)->update(['has_conflict' => true]);
    $this->get("/interne/epreuves/{$test->id}/entretien/{$application->id}")->assertForbidden();
    $this->post("/interne/epreuves/{$test->id}/entretien/{$application->id}", $valid)->assertSessionHas('error');

    expect(InterviewScore::query()->count())->toBe(0);
});

it('entretien à l\'aveugle : un membre ne voit que sa propre grille, et un observateur ne note pas', function () {
    [$posting, $test, $application, $q1, $q2] = entretienAvecGrille();
    [$alice, $bob, $observer] = [membre($posting), membre($posting), membre($posting, CommitteeRole::Observateur)];
    sansConflit($alice, $application);
    sansConflit($bob, $application);
    app(TestService::class)->saveInterviewScores($test, $application, $alice, [$q1->id => ['score' => 4.5, 'comment' => 'SECRET-ALICE'], $q2->id => ['score' => 4.5]]);

    $page = $this->actingAs($bob)->get("/interne/epreuves/{$test->id}/entretien/{$application->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('questions.0.score', null)->where('questions.1.score', null));
    $liste = $this->actingAs($bob)->get("/interne/avis/{$posting->id}/entretiens")->assertOk();
    expect($page->getContent().$liste->getContent())->not->toContain('SECRET-ALICE')->not->toContain('4.5');

    $this->actingAs($observer)->post("/interne/epreuves/{$test->id}/entretien/{$application->id}", ['scores' => [$q1->id => ['score' => 1], $q2->id => ['score' => 1]]])->assertForbidden();
    $this->actingAs(agent())->get("/interne/avis/{$posting->id}/entretiens")->assertForbidden();
});

it('ne laisse pas le RH écraser une note issue des grilles d\'entretien, mais lui permet de noter une absence', function () {
    [$posting, $test, $application, $q1, $q2] = entretienAvecGrille();
    $member = membre($posting);
    sansConflit($member, $application);
    app(TestService::class)->saveInterviewScores($test, $application, $member, [$q1->id => ['score' => 5], $q2->id => ['score' => 5]]);
    $this->actingAs(rh());

    $this->put("/interne/epreuves/{$test->id}/notes", ['results' => [$application->id => ['score' => 2, 'absent' => false]]]);
    expect(TestParticipation::query()->first()->score)->toBe(20.0);

    $this->put("/interne/epreuves/{$test->id}/notes", ['results' => [$application->id => ['absent' => true]]]);
    expect(TestParticipation::query()->first()->absent)->toBeTrue()->and(TestParticipation::query()->first()->score)->toBeNull();
});

it('ne propose de supprimer une épreuve que si personne n\'y est convoqué ni noté', function () {
    $posting = avis(PostingStatus::Epreuves);
    $test = Test::factory()->create(['job_posting_id' => $posting->id]);
    $this->actingAs(rh());

    $this->get("/interne/epreuves/{$test->id}")->assertInertia(fn ($p) => $p->where('test.deletable', true));

    TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => dossier($posting, S::Convoque)->id, 'convoked_at' => now()]);
    $this->get("/interne/epreuves/{$test->id}")->assertInertia(fn ($p) => $p->where('test.deletable', false));
    $this->delete("/interne/epreuves/{$test->id}");
    expect(Test::query()->whereKey($test->id)->exists())->toBeTrue();
});
