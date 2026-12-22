<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\PostingStatus;
use App\Enums\TestType;
use App\Mail\TemplateMail;
use App\Models\QcmAttempt;
use App\Models\QcmQuestion;
use App\Models\Test;
use App\Models\TestParticipation;
use Illuminate\Support\Facades\Mail;

function question(int $correct = 1, float $points = 1, ?string $category = 'Santé publique'): QcmQuestion
{
    return QcmQuestion::query()->create(['category' => $category, 'text' => 'Question '.fake()->unique()->numberBetween(1, 99999), 'options' => ['A', 'B', 'C'], 'correct_option' => $correct, 'points' => $points]);
}

/** QCM de 3 questions (bonnes réponses : option 1), 20 minutes, noté sur 20, avec un candidat convoqué. */
function qcmPret(PostingStatus $status = PostingStatus::Epreuves, array $testAttributes = []): array
{
    $posting = avis($status);
    $test = Test::factory()->type(TestType::Qcm)->create(['job_posting_id' => $posting->id, 'duration_minutes' => 20, 'max_score' => 20, 'scheduled_at' => now()->subHour(), ...$testAttributes]);
    $questions = [question(), question(), question()];
    $test->qcmQuestions()->sync(collect($questions)->mapWithKeys(fn ($q, $i) => [$q->id => ['position' => $i]])->all());
    $application = dossier($posting, S::Convoque);
    $participation = TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $application->id, 'convoked_at' => now(), 'qcm_token' => 'jeton-'.fake()->unique()->uuid()]);

    return [$test, $participation, $questions];
}

it('gère la banque de questions, réservée aux RH', function () {
    $this->actingAs(manager())->get('/interne/qcm-questions')->assertForbidden();
    $this->actingAs(manager())->post('/interne/qcm-questions', [])->assertForbidden();
    $this->actingAs(rh());

    $this->post('/interne/qcm-questions', ['category' => 'Comptabilité', 'text' => 'Que signifie TVA ?', 'options' => ['Taxe sur la valeur ajoutée', 'Taux variable annuel'], 'correct_option' => 0, 'points' => 2])
        ->assertSessionHas('success');
    $this->post('/interne/qcm-questions', ['text' => 'Incomplète', 'options' => ['Une seule'], 'correct_option' => 0, 'points' => 1])->assertSessionHasErrors('options');
    $this->post('/interne/qcm-questions', ['text' => 'Hors limites', 'options' => ['A', 'B'], 'correct_option' => 5, 'points' => 1])->assertStatus(422);

    $question = QcmQuestion::query()->first();
    expect(QcmQuestion::query()->count())->toBe(1)->and($question->points)->toBe(2.0);
    $this->put("/interne/qcm-questions/{$question->id}", ['text' => 'Que veut dire TVA ?', 'options' => ['Taxe sur la valeur ajoutée', 'Autre'], 'correct_option' => 0, 'points' => 1])->assertSessionHas('success');
    $this->get('/interne/qcm-questions?categorie=Comptabilité')->assertInertia(fn ($p) => $p->has('questions.data', 1)->where('questions.data.0.text', 'Que veut dire TVA ?'));
});

it('désactive, sans la supprimer, une question déjà utilisée dans un QCM', function () {
    [$test, , $questions] = qcmPret();
    $libre = question();
    $this->actingAs(rh());

    $this->delete("/interne/qcm-questions/{$questions[0]->id}");
    $this->delete("/interne/qcm-questions/{$libre->id}");

    expect($questions[0]->fresh()->is_active)->toBeFalse()->and(QcmQuestion::query()->find($libre->id))->toBeNull();
});

it('compose un QCM depuis la banque et joint le lien personnel à la convocation', function () {
    Mail::fake();
    $posting = avis(PostingStatus::Epreuves);
    $test = Test::factory()->type(TestType::Qcm)->create(['job_posting_id' => $posting->id, 'duration_minutes' => 15, 'scheduled_at' => null]);
    $application = dossier($posting, S::Preselectionne);
    $this->actingAs(rh());

    $this->post("/interne/epreuves/{$test->id}/convocations", ['ids' => [$application->id]])->assertSessionHas('error'); // pas encore de questions
    $this->put("/interne/epreuves/{$test->id}/qcm", ['question_ids' => [question()->id, question()->id]])->assertSessionHas('success');
    $this->post("/interne/epreuves/{$test->id}/convocations", ['ids' => [$application->id]])->assertSessionHas('success');

    $participation = TestParticipation::query()->first();
    expect($test->qcmQuestions()->count())->toBe(2)->and($participation->qcm_token)->not->toBeNull();
    Mail::assertQueued(TemplateMail::class, fn ($mail) => str_contains($mail->data['consignes'], "/qcm/{$participation->qcm_token}") && $mail->data['lieu'] === 'En ligne');
});

it('présente le test sans jamais envoyer les bonnes réponses au navigateur', function () {
    [$test, $participation] = qcmPret();

    $this->get("/qcm/{$participation->qcm_token}")->assertOk()->assertInertia(fn ($p) => $p->component('public/Qcm')->where('state', 'intro')->where('test.count', 3)->has('questions', 0));
    $this->post("/qcm/{$participation->qcm_token}/demarrer")->assertRedirect("/qcm/{$participation->qcm_token}");

    $response = $this->get("/qcm/{$participation->qcm_token}")->assertInertia(fn ($p) => $p->where('state', 'en_cours')->has('questions', 3)
        ->missing('questions.0.correct_option')->missing('questions.0.points')->where('remaining', fn ($s) => $s > 1190 && $s <= 1200));
    expect($response->getContent())->not->toContain('correct_option');
});

it('corrige automatiquement le QCM et reporte la note sur l\'épreuve', function () {
    [$test, $participation, $questions] = qcmPret();
    $this->post("/qcm/{$participation->qcm_token}/demarrer");

    // 2 bonnes réponses sur 3 → 13,33 / 20
    $this->post("/qcm/{$participation->qcm_token}/reponses", ['answers' => [$questions[0]->id => 1, $questions[1]->id => 1, $questions[2]->id => 0]])
        ->assertRedirect("/qcm/{$participation->qcm_token}");

    $attempt = QcmAttempt::query()->first();
    expect($attempt->score)->toBe(13.33)->and($attempt->submitted_at)->not->toBeNull()
        ->and($participation->fresh()->score)->toBe(13.33);
    $this->get("/qcm/{$participation->qcm_token}")->assertInertia(fn ($p) => $p->where('state', 'termine')->has('questions', 0))
        ->assertDontSee('13.33');
});

it('pondère la correction par les points de chaque question', function () {
    [$test, $participation] = qcmPret();
    [$facile, $difficile] = [question(0, 1), question(2, 3)];
    $test->qcmQuestions()->sync([$facile->id => ['position' => 0], $difficile->id => ['position' => 1]]);
    $this->post("/qcm/{$participation->qcm_token}/demarrer");

    $this->post("/qcm/{$participation->qcm_token}/reponses", ['answers' => [$facile->id => 1, $difficile->id => 2]]);

    expect($participation->fresh()->score)->toBe(15.0); // 3 points sur 4
});

it('n\'autorise qu\'une seule tentative et qu\'un seul envoi', function () {
    [$test, $participation, $questions] = qcmPret();
    $this->post("/qcm/{$participation->qcm_token}/demarrer");

    $this->post("/qcm/{$participation->qcm_token}/demarrer")->assertSessionHas('error');
    $this->post("/qcm/{$participation->qcm_token}/reponses", ['answers' => [$questions[0]->id => 0]]);
    $this->post("/qcm/{$participation->qcm_token}/reponses", ['answers' => [$questions[0]->id => 1, $questions[1]->id => 1, $questions[2]->id => 1]])->assertSessionHas('error');

    expect(QcmAttempt::query()->count())->toBe(1)->and($participation->fresh()->score)->toBe(0.0);
});

it('note zéro un envoi hors délai et clôt les tentatives abandonnées', function () {
    [$test, $participation, $questions] = qcmPret();
    [, $abandon] = qcmPret();
    $this->post("/qcm/{$participation->qcm_token}/demarrer");
    $this->post("/qcm/{$abandon->qcm_token}/demarrer");

    $this->travel(22)->minutes();
    $this->post("/qcm/{$participation->qcm_token}/reponses", ['answers' => [$questions[0]->id => 1, $questions[1]->id => 1, $questions[2]->id => 1]]);
    $this->artisan('recrutement:rappels-convocations');

    expect($participation->fresh()->score)->toBe(0.0)
        ->and($abandon->fresh()->score)->toBe(0.0)
        ->and(QcmAttempt::query()->whereNull('submitted_at')->count())->toBe(0);
});

it('accepte un envoi dans la minute de tolérance après la fin du temps', function () {
    [$test, $participation, $questions] = qcmPret();
    $this->post("/qcm/{$participation->qcm_token}/demarrer");

    $this->travel(20)->minutes();
    $this->travel(30)->seconds();
    $this->post("/qcm/{$participation->qcm_token}/reponses", ['answers' => [$questions[0]->id => 1, $questions[1]->id => 1, $questions[2]->id => 1]]);

    expect($participation->fresh()->score)->toBe(20.0);
});

it('ferme l\'accès au QCM hors de l\'étape « Épreuves », avant l\'ouverture ou après désistement', function () {
    [, $horsEtape] = qcmPret(PostingStatus::Deliberation);
    [, $tropTot] = qcmPret(PostingStatus::Epreuves, ['scheduled_at' => now()->addDay()]);
    [, $desiste] = qcmPret();
    $desiste->application->update(['status' => S::Desiste]);

    foreach ([$horsEtape, $tropTot, $desiste] as $participation) {
        $this->get("/qcm/{$participation->qcm_token}")->assertInertia(fn ($p) => $p->where('state', 'indisponible'));
        $this->post("/qcm/{$participation->qcm_token}/demarrer")->assertSessionHas('error');
    }
    $this->get('/qcm/jeton-inconnu')->assertNotFound();
    expect(QcmAttempt::query()->count())->toBe(0);
});

it('verrouille la sélection des questions dès qu\'un candidat a commencé', function () {
    [$test, $participation] = qcmPret();
    $this->post("/qcm/{$participation->qcm_token}/demarrer");

    $this->actingAs(rh())->put("/interne/epreuves/{$test->id}/qcm", ['question_ids' => [question()->id]])->assertSessionHas('error');
    expect($test->qcmQuestions()->count())->toBe(3);
});
