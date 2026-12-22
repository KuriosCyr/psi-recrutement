<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\CommitteeRole;
use App\Enums\PostingStatus as P;
use App\Enums\RequestStatus;
use App\Enums\TestType;
use App\Exceptions\BusinessRuleException;
use App\Mail\TemplateMail;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\ConflictDeclaration;
use App\Models\QcmQuestion;
use App\Models\RecruitmentRequest;
use App\Models\Test;
use App\Models\TestParticipation;
use App\Services\Anonymizer;
use App\Services\QcmService;
use App\Services\ReportService;
use App\Services\Scoring\PostingScoreService;
use App\Services\ScreeningService;
use App\Services\TestService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/** Points « importants » de la revue : chaque test reproduit le défaut d'origine. */

/** Avis aux épreuves, un entretien avec une question sur 10, un candidat convoqué. */
function entretienSurGrille(): array
{
    $posting = avis(P::Epreuves);
    $test = Test::factory()->type(TestType::Entretien)->create(['job_posting_id' => $posting->id, 'title' => 'Entretien', 'max_score' => 20]);
    $question = $test->interviewQuestions()->create(['label' => 'Q', 'max_score' => 10, 'position' => 0]);
    $application = dossier($posting, S::Convoque);
    TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $application->id, 'convoked_at' => now()]);

    return [$posting, $test, $question, $application];
}

function noterEntretien($member, Test $test, $question, Application $application, float $score): void
{
    app(ScreeningService::class)->declareConflicts($test->posting, $member, [$application->id => ['has_conflict' => false]]);
    app(TestService::class)->saveInterviewScores($test, $application, $member, [$question->id => ['score' => $score]]);
}

function qcmEnCours(): array
{
    $posting = avis(P::Epreuves);
    $test = Test::factory()->type(TestType::Qcm)->create(['job_posting_id' => $posting->id, 'duration_minutes' => 20, 'max_score' => 20, 'scheduled_at' => now()->subHour()]);
    $question = QcmQuestion::query()->create(['text' => '2 + 2 ?', 'options' => ['3', '4'], 'correct_option' => 1, 'points' => 1]);
    $test->qcmQuestions()->attach($question->id, ['position' => 0]);
    $application = dossier($posting, S::Convoque);
    $participation = TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $application->id, 'convoked_at' => now(), 'qcm_token' => 'jeton-procedure']);

    return [$posting, $test, $question, $participation];
}

// ---------------------------------------------------------------- Présélection

it('refuse de présélectionner ou d\'écarter en liste un dossier que personne n\'a noté', function (string $key) {
    [$posting] = avisAvecGrille();
    membre($posting);
    $application = dossier($posting, S::EnExamen);

    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/preselection/valider", [$key => [$application->id], 'reason' => 'Sous le seuil', 'incomplete_reason' => 'Urgent'])
        ->assertSessionHas('error', fn ($m) => str_contains($m, $application->reference));
    expect($application->fresh()->status)->toBe(S::EnExamen);
})->with(['selected', 'rejected']);

it('refuse aussi de présélectionner sans note depuis la fiche du dossier', function () {
    [$posting] = avisAvecGrille();
    membre($posting);
    $application = dossier($posting, S::EnExamen);

    $this->actingAs(rh())->get("/interne/dossiers/{$application->id}")
        ->assertInertia(fn ($p) => $p->where('transitions', fn ($t) => ! collect($t)->contains('value', 'preselectionne')));
    $this->post("/interne/dossiers/{$application->id}/statut", ['status' => 'preselectionne', 'reason' => 'Bon profil'])->assertSessionHas('error');
    expect($application->fresh()->status)->toBe(S::EnExamen);
});

it('exige un motif, gardé dans l\'historique, pour décider sans tous les évaluateurs', function () {
    [$posting] = avisAvecGrille();
    [$alice] = [membre($posting), membre($posting)];
    [$enListe, $surFiche] = [dossier($posting, S::EnExamen), dossier($posting, S::EnExamen)];
    noter($alice, $enListe, true, 9, 5);
    noter($alice, $surFiche, true, 9, 5);
    $url = "/interne/avis/{$posting->id}/preselection/valider";

    $this->actingAs(rh())->post($url, ['selected' => [$enListe->id]])->assertSessionHasErrors('incomplete_reason');
    $this->post($url, ['selected' => [$enListe->id], 'incomplete_reason' => 'Bob en mission'])->assertSessionHas('success');
    expect($enListe->fresh()->status)->toBe(S::Preselectionne)
        ->and($enListe->statusLogs()->first()->reason)->toContain('1 évaluateur(s) sur 2')->toContain('Bob en mission');

    $this->get("/interne/dossiers/{$surFiche->id}")
        ->assertInertia(fn ($p) => $p->where('transitions', fn ($t) => collect($t)->firstWhere('value', 'preselectionne')['needs_reason'] === true));
    $this->post("/interne/dossiers/{$surFiche->id}/statut", ['status' => 'preselectionne'])->assertSessionHas('error');
    $this->post("/interne/dossiers/{$surFiche->id}/statut", ['status' => 'preselectionne', 'reason' => 'Bob en mission'])->assertSessionHas('success');
});

// ---------------------------------------------------------------- Entretien et absence

it('signale un entretien noté par une partie du jury, sans compter les membres en conflit', function () {
    [$posting, $test, $question, $application] = entretienSurGrille();
    [$alice, $bob, $carole] = [membre($posting), membre($posting), membre($posting)];
    membre($posting, CommitteeRole::Observateur);
    $row = fn () => app(PostingScoreService::class)->ranking($posting->fresh())->first();

    noterEntretien($alice, $test, $question, $application, 8);
    expect($row()['complete'])->toBeFalse()->and($row()['missing'])->toContain('Entretien : 1 évaluateur sur 3');

    noterEntretien($bob, $test, $question, $application, 6);
    app(ScreeningService::class)->declareConflicts($posting, $carole, [$application->id => ['has_conflict' => true]]);
    expect(collect($row()['missing'])->filter(fn ($m) => str_starts_with($m, 'Entretien')))->toBeEmpty();
});

it('retrouve la note d\'entretien ou de QCM quand une absence est décochée', function () {
    [$posting, $test, $question, $application] = entretienSurGrille();
    noterEntretien(membre($posting), $test, $question, $application, 8);
    $this->actingAs(rh());
    foreach ([[true, null], [false, 16.0]] as [$absent, $score]) {
        $this->put("/interne/epreuves/{$test->id}/notes", ['results' => [$application->id => ['absent' => $absent]]])->assertSessionHas('success');
        expect($test->participations()->first()->score)->toBe($score);
    }

    [, $qcm, $q, $participation] = qcmEnCours();
    $attempt = app(QcmService::class)->start($participation);
    app(QcmService::class)->submit($attempt, [$q->id => 1]);
    foreach ([[true, null], [false, 20.0]] as [$absent, $score]) {
        $this->put("/interne/epreuves/{$qcm->id}/notes", ['results' => [$participation->application_id => ['absent' => $absent]]])->assertSessionHas('success');
        expect($participation->fresh()->score)->toBe($score);
    }
});

it('ne retire plus un membre qui a noté un entretien', function () {
    [$posting, $test, $question, $application] = entretienSurGrille();
    $member = membre($posting);
    noterEntretien($member, $test, $question, $application, 8);
    $membership = $posting->committeeMembers()->first();

    $this->actingAs(rh())->delete("/interne/avis/{$posting->id}/comite/{$membership->id}")->assertSessionHas('error');
    expect($membership->fresh())->not->toBeNull();
});

// ---------------------------------------------------------------- QCM

it('fige une question de QCM dès qu\'un candidat a commencé', function () {
    [, , $question, $participation] = qcmEnCours();
    $data = ['text' => '2 + 2 ?', 'options' => ['3', '4'], 'points' => 1, 'is_active' => true];
    $this->actingAs(rh())->put("/interne/qcm-questions/{$question->id}", $data + ['correct_option' => 1, 'category' => 'Calcul'])->assertSessionHas('success');

    app(QcmService::class)->start($participation);
    $this->put("/interne/qcm-questions/{$question->id}", $data + ['correct_option' => 0])->assertSessionHas('error');
    expect($question->fresh()->correct_option)->toBe(1);
    // La catégorie, sans effet sur la note, reste modifiable.
    $this->put("/interne/qcm-questions/{$question->id}", $data + ['correct_option' => 1, 'category' => 'Logique'])->assertSessionHas('success');
});

it('refuse une copie une fois l\'avis clos et ne note plus rien', function (P $stage) {
    [$posting, , $question, $participation] = qcmEnCours();
    app(QcmService::class)->start($participation);
    $posting->update(['status' => $stage]);

    $this->get('/qcm/jeton-procedure')->assertInertia(fn ($p) => $p->where('state', 'indisponible')->where('questions', []));
    $this->post('/qcm/jeton-procedure/reponses', ['answers' => [$question->id => 1]])->assertSessionHas('error');
    $this->travel(2)->hours();
    expect(app(QcmService::class)->finalizeExpired())->toBe(0)->and($participation->fresh()->score)->toBeNull();
})->with([P::Termine, P::Annule]);

it('n\'ouvre pas la délibération pendant qu\'un candidat compose', function () {
    [$posting, , , $participation] = qcmEnCours();
    app(QcmService::class)->start($participation);
    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/etape", ['status' => 'deliberation'])->assertSessionHas('error');
    expect($posting->fresh()->status)->toBe(P::Epreuves);

    // Temps écoulé sans envoi : la copie est notée zéro, la délibération peut s'ouvrir.
    $this->travel(1)->hours();
    $this->post("/interne/avis/{$posting->id}/etape", ['status' => 'deliberation'])->assertSessionHas('success');
    expect($participation->fresh()->score)->toBe(0.0);
});

// ---------------------------------------------------------------- Ce que voit le candidat

it('montre le même écran à un candidat écarté et à un candidat encore en lice', function (P $stage, S $refuse, S $enLice, bool $convoque) {
    $candidate = candidat();
    $posting = avis($stage);
    $test = Test::factory()->create(['job_posting_id' => $posting->id]);
    $vue = function (S $status) use ($candidate, $posting, $test, $convoque) {
        $application = dossier($posting, $status, ['candidate_id' => $candidate->id]);
        if ($convoque) {
            TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $application->id, 'convoked_at' => now()]);
        }
        $shown = $this->actingAs($candidate, 'candidate')->get('/candidat')->inertiaProps('applications')[0];
        $application->update(['candidate_id' => null]);

        return collect($shown)->except(['id', 'reference'])->all();
    };

    expect($vue($refuse))->toBe($vue($enLice));
})->with([
    'avant la présélection' => [P::Publie, S::Ecarte, S::Recue, false],
    'à la présélection' => [P::Preselection, S::Ecarte, S::EnExamen, false],
    'aux épreuves' => [P::Epreuves, S::NonRetenu, S::Convoque, true],
    'en délibération' => [P::Deliberation, S::NonRetenu, S::Retenu, true],
]);

it('enregistre le désistement d\'un candidat déjà écarté sans rien lui révéler', function () {
    Mail::fake();
    $candidate = candidat();
    $posting = avis(P::Deliberation);
    $application = dossier($posting, S::Ecarte, ['candidate_id' => $candidate->id]);

    $this->actingAs($candidate, 'candidate')->post("/candidat/candidatures/{$application->id}/desistement")->assertSessionHas('success');
    $this->get('/candidat')->assertInertia(fn ($p) => $p->where('applications.0.status_label', 'Clos (désistement)')->where('applications.0.can_withdraw', false));
    expect($application->fresh()->status)->toBe(S::Ecarte)->and($application->fresh()->withdrawn_at)->not->toBeNull();

    // Le RH ne peut plus le repêcher, et aucune lettre de regret ne part.
    $this->actingAs(rh(), 'web')->post("/interne/dossiers/{$application->id}/statut", ['status' => 'en_examen', 'reason' => 'Erreur'])->assertSessionHas('error');
    $posting->update(['status' => P::Termine]);
    expect(app(ReportService::class)->notifyDecisions($posting->fresh()))->toBe(0);
});

// ---------------------------------------------------------------- Dépôt : adresse d'autrui et doublons

it('permet au titulaire d\'une adresse de reprendre la main sur un dossier déposé par un autre', function () {
    Storage::fake('local');
    Mail::fake();
    $posting = avis();
    $envoyer = fn (string $prenom) => $this->post("/avis/{$posting->slug}/postuler", [
        'first_name' => $prenom, 'last_name' => 'Zinsou', 'email' => 'afi@exemple.bj', 'phone' => '0196223344', 'gender' => 'F', 'city' => 'Cotonou',
        'consent' => true, 'site_web' => '', 'documents' => [['token' => televerser(), 'type' => 'cv']],
    ]);

    $envoyer('Usurpateur')->assertSessionHasNoErrors();
    $envoyer('Afi')->assertSessionHas('error');
    $envoyer('Afi')->assertSessionHas('error');

    $lien = null;
    Mail::assertQueued(TemplateMail::class, function ($mail) use (&$lien) {
        return $mail->templateKey === 'candidature_existante' && $mail->hasTo('afi@exemple.bj') && ($lien = $mail->data['lien']);
    });
    expect(Mail::queued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'candidature_existante'))->toHaveCount(1); // Pas d'inondation de la boîte.

    $this->post($lien.'/desistement')->assertSessionHas('success');
    $envoyer('Afi')->assertSessionHasNoErrors()->assertSessionHas('success');
    expect($posting->applications()->whereNull('withdrawn_at')->pluck('first_name')->all())->toBe(['Afi']);
});

it('interdit en base deux candidatures en ligne actives avec la même adresse', function () {
    $posting = avis();
    $key = Application::activeKey($posting->id, 'Afi@Exemple.bj ');
    expect($key)->toBe(Application::activeKey($posting->id, 'afi@exemple.bj'));
    dossier($posting, S::Recue, ['active_key' => $key]);

    expect(fn () => dossier($posting, S::Recue, ['active_key' => $key]))->toThrow(UniqueConstraintViolationException::class);
});

it('traite un envoi simultané comme un doublon, pas comme une panne', function () {
    Storage::fake('local');
    Mail::fake();
    $posting = avis();
    $token = televerser();
    // L'autre envoi s'enregistre juste après le contrôle, avant l'écriture.
    $done = false;
    DB::listen(function ($query) use (&$done, $posting) {
        if (! $done && str_starts_with($query->sql, 'select * from') && str_contains($query->sql, 'withdrawn_at')) {
            $done = true;
            dossier($posting, S::Recue, ['email' => 'afi@exemple.bj', 'active_key' => Application::activeKey($posting->id, 'afi@exemple.bj')]);
        }
    });

    $this->post("/avis/{$posting->slug}/postuler", [
        'first_name' => 'Afi', 'last_name' => 'Zinsou', 'email' => 'afi@exemple.bj', 'phone' => '0196223344', 'gender' => 'F', 'city' => 'Cotonou',
        'consent' => true, 'site_web' => '', 'documents' => [['token' => $token, 'type' => 'cv']],
    ])->assertSessionHas('error', fn ($m) => str_contains($m, 'existe déjà'));
    expect($done)->toBeTrue()->and($posting->applications()->count())->toBe(1);
});

// ---------------------------------------------------------------- Demandes et publication

it('interdit à un DRH de valider sa propre demande', function () {
    Mail::fake();
    $drh = drh();
    $demande = RecruitmentRequest::factory()->status(RequestStatus::Soumise)->create(['user_id' => $drh->id]);

    $this->actingAs($drh)->get("/interne/demandes/{$demande->id}")->assertInertia(fn ($p) => $p->where('can.decide', false)->where('ownDecision', true));
    $this->post("/interne/demandes/{$demande->id}/decision", ['decision' => 'validee'])->assertForbidden();
    $this->actingAs(drh())->post("/interne/demandes/{$demande->id}/decision", ['decision' => 'validee'])->assertSessionHas('success');
});

it('réserve au DRH la publication d\'un avis sans demande validée, et la trace', function () {
    $posting = avis(P::Brouillon, ['published_at' => null]);
    $url = "/interne/avis/{$posting->id}";

    $this->actingAs(rh())->get($url)->assertInertia(fn ($p) => $p->where('needsDrh', true)->where('transitions', fn ($t) => ! collect($t)->contains('value', 'publie')));
    $this->post("{$url}/etape", ['status' => 'publie'])->assertSessionHas('error');
    expect($posting->fresh()->status)->toBe(P::Brouillon);

    $this->actingAs(drh())->post("{$url}/etape", ['status' => 'publie'])->assertSessionHas('success');
    expect(AuditLog::query()->where('action', 'avis.sans_demande')->count())->toBe(1);

    // Rouvrir un avis déjà publié ne redemande rien.
    $posting->fresh()->update(['status' => P::Cloture]);
    $this->actingAs(rh())->post("{$url}/etape", ['status' => 'publie'])->assertSessionHas('success');
});

it('laisse le RH publier un avis issu d\'une demande validée', function () {
    $demande = RecruitmentRequest::factory()->status(RequestStatus::Validee)->create();
    $posting = avis(P::Brouillon, ['published_at' => null, 'recruitment_request_id' => $demande->id]);

    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/etape", ['status' => 'publie'])->assertSessionHas('success');
    expect(AuditLog::query()->where('action', 'avis.sans_demande')->exists())->toBeFalse();
});

// ---------------------------------------------------------------- Procès-verbal

it('inscrit au PV les conflits, les notes manquantes et le RH entré au jury après coup', function () {
    ['posting' => $posting, 'apps' => $apps, 'members' => $members] = concours();
    $screening = app(ScreeningService::class);
    $rh = rh();
    $html = fn () => html_entity_decode(view('pdf.rapport', ['r' => app(ReportService::class)->snapshot($posting->fresh(), 'Recommandation du comité.', $rh, 1)])->render(), ENT_QUOTES);

    expect($html())->toContain('Aucun conflit d\'intérêts')->not->toContain('Exception :');

    $this->actingAs($rh);
    foreach (['Afi', 'Brice'] as $name) {
        $screening->declareConflicts($posting, $members[1], [$apps[$name]->id => ['has_conflict' => true, 'comment' => 'Cousin germain']]);
    }
    $screening->liftConflict($members[1]->hasMany(ConflictDeclaration::class)->where('application_id', $apps['Brice']->id)->first(), $rh, 'Homonymie vérifiée');
    $this->travel(1)->days();
    $tardif = membre($posting, CommitteeRole::Membre, rh());

    expect($html())->toContain('N\'a pas évalué ce candidat')->toContain('Homonymie vérifiée')->not->toContain('Cousin germain')
        ->toContain("Exception : {$tardif->name}")->toContain('Notes incomplètes');
});

it('prévoit une signature pour chaque évaluateur, même au-delà de quatre', function () {
    ['posting' => $posting] = concours();
    $members = collect(range(1, 4))->map(fn () => membre($posting));
    $observer = membre($posting, CommitteeRole::Observateur);
    $html = view('pdf.rapport', ['r' => app(ReportService::class)->snapshot($posting->fresh(), 'Recommandation.', rh(), 1)])->render();
    $signatures = substr($html, strpos($html, '8. Signatures'));

    $members->each(fn ($m) => expect($signatures)->toContain(e($m->name)));
    expect($signatures)->not->toContain(e($observer->name));
});

it('périme le PV si un conflit est levé après sa génération', function () {
    Storage::fake('local');
    ['posting' => $posting, 'apps' => $apps, 'members' => $members] = concours();
    foreach ($apps as $application) {
        $application->update(['status' => S::NonRetenu]);
    }
    // Un observateur ne note pas : ni les notes ni le classement ne bougent, seule la liste des conflits change.
    $observer = membre($posting, CommitteeRole::Observateur);
    $screening = app(ScreeningService::class);
    $screening->declareConflicts($posting, $observer, [$apps['Afi']->id => ['has_conflict' => true]]);
    $reports = app(ReportService::class);
    $report = $reports->generate($posting->fresh(), 'Recommandation du comité.', rh());

    $screening->liftConflict(ConflictDeclaration::query()->where('user_id', $observer->id)->first(), rh(), 'Erreur de saisie');
    expect(fn () => $reports->validate($report->fresh(), drh()))->toThrow(BusinessRuleException::class, 'ont changé');
});

it('efface à l\'anonymisation la clé dérivée de l\'adresse du candidat', function () {
    $posting = avis();
    $application = dossier($posting, S::Recue, ['active_key' => Application::activeKey($posting->id, 'afi@exemple.bj')]);

    app(Anonymizer::class)->anonymize($application);
    expect($application->fresh()->active_key)->toBeNull();
});
