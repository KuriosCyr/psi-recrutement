<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\PostingStatus as P;
use App\Enums\RequestStatus;
use App\Enums\TestType;
use App\Mail\TemplatePreview;
use App\Models\ConflictDeclaration;
use App\Models\EmailTemplate;
use App\Models\QcmAttempt;
use App\Models\QcmQuestion;
use App\Models\RecruitmentRequest;
use App\Models\Test as Epreuve;
use App\Models\TestParticipation;
use App\Services\QcmService;
use App\Services\SystemHealth;
use App\Support\EmailTemplates;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

function controle(string $label): array
{
    return collect(app(SystemHealth::class)->checks())->firstWhere('label', $label);
}

/** QCM de 2 questions (bonne réponse : option 1), déjà commencé. */
function qcmCommence(): array
{
    $posting = avis(P::Epreuves);
    $test = Epreuve::factory()->type(TestType::Qcm)->create(['job_posting_id' => $posting->id, 'duration_minutes' => 20, 'max_score' => 20, 'scheduled_at' => now()->subHour()]);
    $questions = collect([1, 2])->map(fn ($i) => QcmQuestion::query()->create(['text' => "Question {$i}", 'options' => ['A', 'B', 'C'], 'correct_option' => 1, 'points' => 1]));
    $test->qcmQuestions()->sync($questions->mapWithKeys(fn ($q, $i) => [$q->id => ['position' => $i]])->all());
    $participation = TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => dossier($posting, S::Convoque)->id, 'convoked_at' => now(), 'qcm_token' => 'jeton-'.fake()->unique()->uuid()]);
    test()->post("/qcm/{$participation->qcm_token}/demarrer");

    return ["/qcm/{$participation->qcm_token}", $participation, $questions];
}

// ---------------------------------------------------------------- Conflits d'intérêts

it('n\'enregistre que les déclarations réellement faites, et refuse une réponse vide', function () {
    [$posting] = avisAvecGrille();
    $membre = membre($posting);
    [$a, $b] = [dossier($posting, S::EnExamen), dossier($posting, S::EnExamen)];
    $url = "/interne/avis/{$posting->id}/evaluation/conflits";
    $this->actingAs($membre);

    $this->post($url, ['declarations' => [$a->id => ['has_conflict' => null, 'comment' => '']]])->assertSessionHasErrors();
    $this->post($url, ['declarations' => [$a->id => ['has_conflict' => false, 'comment' => '']]])->assertSessionHasNoErrors();

    expect(ConflictDeclaration::query()->pluck('application_id')->all())->toBe([$a->id]);
    $this->get("/interne/evaluation/{$b->id}")->assertRedirect("/interne/avis/{$posting->id}/evaluation");
});

// ---------------------------------------------------------------- Demandes

it('ne propose le lien vers l\'avis qu\'à ceux qui peuvent l\'ouvrir', function () {
    $manager = manager();
    $demande = RecruitmentRequest::factory()->status(RequestStatus::Validee)->create(['user_id' => $manager->id]);
    $posting = avis(P::Publie, ['recruitment_request_id' => $demande->id]);

    foreach ([[$manager, false, 403], [rh(), true, 200]] as [$user, $open, $status]) {
        $this->actingAs($user)->get('/interne/demandes')->assertInertia(fn ($p) => $p->where('requests.data.0.posting.can_open', $open));
        $this->get("/interne/demandes/{$demande->id}")->assertInertia(fn ($p) => $p->where('request.posting.can_open', $open));
        $this->get("/interne/avis/{$posting->id}")->assertStatus($status);
    }
});

// ---------------------------------------------------------------- QCM

it('garde les réponses au fil du QCM et note un test jamais envoyé sur ce qui a été enregistré', function () {
    [$url, $participation, $q] = qcmCommence();

    $this->putJson("{$url}/reponses", ['answers' => [$q[0]->id => 1, 999999 => 1]])->assertOk()->assertJson(['saved' => true]);
    expect($participation->fresh()->score)->toBeNull()->and(QcmAttempt::query()->first()->answers)->toBe([$q[0]->id => 1]);
    // Un autre téléphone retrouve les réponses.
    $this->get($url)->assertInertia(fn ($p) => $p->where('state', 'en_cours')->where("saved.{$q[0]->id}", 1)->missing('questions.0.correct_option'));

    $this->travel(22)->minutes();
    expect(app(QcmService::class)->finalizeExpired())->toBe(1)->and($participation->fresh()->score)->toBe(10.0);
});

it('note un envoi trop tardif sur les seules réponses enregistrées à temps', function () {
    [$url, $participation, $q] = qcmCommence();
    $this->putJson("{$url}/reponses", ['answers' => [$q[0]->id => 1]]);

    $this->travel(22)->minutes();
    $this->putJson("{$url}/reponses", ['answers' => [$q[0]->id => 1, $q[1]->id => 1]])->assertJson(['saved' => false]);
    $this->post("{$url}/reponses", ['answers' => [$q[0]->id => 1, $q[1]->id => 1]]);

    expect($participation->fresh()->score)->toBe(10.0);
});

it('n\'accepte plus d\'enregistrement après l\'envoi ni sur un avis clos', function () {
    [$url, $participation, $q] = qcmCommence();
    $this->post("{$url}/reponses", ['answers' => [$q[0]->id => 0]]);
    $this->putJson("{$url}/reponses", ['answers' => [$q[0]->id => 1]])->assertJson(['saved' => false]);
    expect(QcmAttempt::query()->first()->answers)->toBe([$q[0]->id => 0])->and($participation->fresh()->score)->toBe(0.0);

    [$autre, $p2, $q2] = qcmCommence();
    $p2->test->posting->update(['status' => P::Annule]);
    $this->putJson("{$autre}/reponses", ['answers' => [$q2[0]->id => 1]])->assertJson(['saved' => false]);
});

it('limite le QCM par lien personnel, pas par adresse IP partagée', function () {
    [$premier] = qcmCommence();
    [$second] = qcmCommence();
    foreach (range(1, 60) as $i) {
        $this->putJson("{$premier}/reponses", ['answers' => []]);
    }

    $this->putJson("{$premier}/reponses", ['answers' => []])->assertStatus(429);
    $this->putJson("{$second}/reponses", ['answers' => []])->assertOk();
});

// ---------------------------------------------------------------- Modèles d'e-mails

it('montre un aperçu du texte en cours de saisie, sans rien enregistrer', function () {
    EmailTemplates::sync();
    $template = EmailTemplate::query()->where('key', 'convocation')->firstOrFail();
    $data = ['subject' => 'Bonjour {{ prenom }}', 'body' => 'Texte **important** pour {{ prenom }}'];

    $this->actingAs(rh())->postJson("/interne/admin/gabarits/{$template->id}/apercu", $data)->assertForbidden();
    $this->postJson("/interne/admin/gabarits/{$template->id}/essai", $data)->assertForbidden();
    $this->actingAs(admin());
    $response = $this->postJson("/interne/admin/gabarits/{$template->id}/apercu", $data)->assertOk()->assertJson(['subject' => 'Bonjour Afi']);
    expect($response->json('html'))->toContain('important</strong> pour Afi')->toContain('logo')
        ->and($template->fresh()->subject)->not->toBe('Bonjour {{ prenom }}');
    $this->postJson("/interne/admin/gabarits/{$template->id}/apercu", ['body' => '{{ inconnue }}'] + $data)->assertJsonValidationErrors('body');
});

it('garde les retours à la ligne simples, sans casser les listes', function () {
    $html = (string) (new TemplatePreview('Objet', "Liste :\n\n- un\n- deux\n\nCordialement,\r\nLes Ressources humaines"))->render();
    expect($html)->toMatch('/Cordialement,<br[^>]*>\s*Les Ressources/')->and(substr_count($html, '<li'))->toBe(2);
});

it('envoie l\'essai à l\'administrateur seulement, et tout de suite', function () {
    Mail::fake();
    EmailTemplates::sync();
    $admin = admin();
    $template = EmailTemplate::query()->firstOrFail();

    $this->actingAs($admin)->post("/interne/admin/gabarits/{$template->id}/essai", ['subject' => 'Essai', 'body' => 'Texte'])->assertRedirect();

    Mail::assertSentCount(1);
    Mail::assertSent(TemplatePreview::class, fn ($m) => $m->hasTo($admin->email) && $m->envelope()->subject === '[Essai] Essai');
    Mail::assertNothingQueued();
});

it('explique un échec SMTP au lieu d\'afficher une erreur', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.url' => null]);
    EmailTemplates::sync();

    $this->actingAs(admin())->post('/interne/admin/gabarits/'.EmailTemplate::query()->value('id').'/essai', ['subject' => 'Essai', 'body' => 'Texte'])
        ->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'échoué'));
});

it('a une donnée d\'exemple pour chaque variable de chaque modèle', function () {
    $variables = collect(EmailTemplates::defaults())->pluck('variables')->flatten()->unique();
    expect($variables->diff(array_keys(EmailTemplates::SAMPLE))->all())->toBe([]);
});

// ---------------------------------------------------------------- État du système

it('montre l\'état du système à l\'administrateur, à personne d\'autre', function () {
    $this->actingAs(admin())->get('/interne/tableau-de-bord')->assertInertia(fn ($p) => $p->has('health', 10));
    foreach ([rh(), drh(), manager(), agent()] as $user) {
        $this->actingAs($user)->get('/interne/tableau-de-bord')->assertInertia(fn ($p) => $p->where('health', null));
    }
});

it('signale les pannes silencieuses', function () {
    config(['queue.default' => 'database']);
    expect(controle('Tâches automatiques')['level'])->toBe('attention')
        ->and(controle('File d\'attente')['level'])->toBe('ok')
        ->and(controle('Équipe')['level'])->toBe('erreur');

    $job = ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'created_at' => now()->timestamp];
    DB::table('jobs')->insert($job + ['available_at' => now()->subMinutes(30)->timestamp]);
    Cache::forever(SystemHealth::HEARTBEAT, now()->timestamp);
    drh();
    rh();
    expect(controle('File d\'attente'))->level->toBe('erreur')->detail->toContain('30 minutes')
        ->and(controle('Tâches automatiques')['level'])->toBe('ok')
        ->and(controle('Équipe')['level'])->toBe('ok');

    $this->travel(20)->minutes();
    expect(controle('Tâches automatiques')['level'])->toBe('attention');
});

it('refuse une configuration de développement sur une adresse publique', function (string $url, bool $debug, string $level) {
    config(['app.url' => $url, 'app.debug' => $debug]);
    expect(controle('Configuration')['level'])->toBe($level);
})->with([
    ['http://recrutement.local', true, 'ok'],
    ['http://localhost', true, 'ok'],
    ['https://recrutement.example.org', true, 'erreur'],
    ['https://recrutement.example.org', false, 'ok'],
]);

it('crée des tables InnoDB, avec clés étrangères, quel que soit le réglage de MySQL', function () {
    expect(config('database.connections.mysql.engine'))->toBe('InnoDB');
});

// ---------------------------------------------------------------- Pages d'erreur et sécurité

it('affiche des pages d\'erreur en français avec le logo', function () {
    config(['app.debug' => false]);
    Route::get('/essai-erreur/{code}', fn (int $code) => abort($code));

    foreach ([403 => 'Accès refusé', 404 => 'Page introuvable', 419 => 'Page expirée', 429 => 'Trop de tentatives', 500 => 'Une erreur est survenue', 503 => 'Maintenance en cours'] as $code => $titre) {
        $this->get("/essai-erreur/{$code}")->assertStatus($code)->assertSee($titre)->assertSee('/images/logo.png');
    }
    $this->actingAs(manager())->get('/interne/admin/utilisateurs')->assertForbidden()->assertSee('Accès refusé')->assertDontSee('unauthorized')->assertSee('/interne/tableau-de-bord');
});

it('garde le motif français d\'un accès refusé', function () {
    [$posting] = avisAvecGrille();
    $membre = membre($posting);
    $dossier = dossier($posting, S::EnExamen);
    ConflictDeclaration::query()->create(['user_id' => $membre->id, 'application_id' => $dossier->id, 'job_posting_id' => $posting->id, 'has_conflict' => true, 'declared_at' => now()]);

    $this->actingAs($membre)->get("/interne/evaluation/{$dossier->id}")->assertForbidden()->assertSee('intérêts déclaré sur ce candidat', false);
});

it('ramène au formulaire quand la session a expiré', function () {
    Route::middleware('web')->put('/essai-expire', fn () => throw new TokenMismatchException);

    $this->from('/avis')->put('/essai-expire', [], ['X-Inertia' => 'true'])->assertStatus(303)->assertRedirect('/avis')->assertSessionHas('error');
    $this->put('/essai-expire')->assertStatus(419);
});

it('interdit les scripts extérieurs ou écrits dans la page', function () {
    $policy = $this->get('/')->headers->get('Content-Security-Policy');
    expect($policy)->toContain("script-src 'self';")->toContain("object-src 'none'")->toContain("frame-ancestors 'self'");
});
