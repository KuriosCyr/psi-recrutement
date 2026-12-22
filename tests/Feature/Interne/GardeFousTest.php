<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\CommitteeRole;
use App\Enums\PostingStatus as P;
use App\Enums\TestType;
use App\Models\AuditLog;
use App\Models\CommitteeMember;
use App\Models\ConflictDeclaration;
use App\Models\Document;
use App\Models\FinalReport;
use App\Models\JobPosting;
use App\Models\Setting;
use App\Models\Test;
use App\Models\TestParticipation;
use App\Models\User;
use App\Services\Scoring\PostingScoreService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/*
| Règles qui protègent un recrutement contre la contestation : conflits d'intérêts,
| rapport à jour, règles de calcul figées, décisions au bon moment, séparation RH / comité.
*/

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
});

/** Rang et note finale par prénom. */
function classement(JobPosting $posting): array
{
    return app(PostingScoreService::class)->ranking($posting->fresh())
        ->mapWithKeys(fn ($r) => [$r['application']->first_name => [$r['rank'], $r['final']]])->all();
}

function donneesEpreuve(Test $test, array $overrides = []): array
{
    return [...$test->fresh()->only(['title', 'max_score', 'weight', 'eliminatory_threshold', 'duration_minutes']), 'type' => $test->type->value, ...$overrides];
}

function donneesAvis(JobPosting $posting, array $overrides = []): array
{
    return [...$posting->only(['title', 'location', 'positions_count', 'description']), 'type' => $posting->type->value, 'contract_type' => $posting->contract_type->value, ...$overrides];
}

/** Concours décidé (Afi retenue) avec un premier rapport généré par un RH. */
function concoursAvecRapport(): array
{
    $c = concours();
    $decisions = collect($c['apps'])->mapWithKeys(fn ($a, $nom) => [$a->id => $nom === 'Afi' ? 'retenu' : 'non_retenu'])->all();
    test()->actingAs(rh())->post("/interne/avis/{$c['posting']->id}/synthese/decisions", ['decisions' => $decisions]);
    test()->post("/interne/avis/{$c['posting']->id}/rapports", ['recommendation' => 'Le comité recommande Afi.']);

    return $c + ['report' => FinalReport::query()->first()];
}

// ---------------------------------------------------------------- Conflit d'intérêts à l'entretien

it('recalcule la note d\'entretien quand un membre déclare un conflit après avoir noté', function () {
    $posting = avis(P::Epreuves);
    [$ami, $neutre] = [membre($posting), membre($posting)];
    $test = Test::factory()->type(TestType::Entretien)->create(['job_posting_id' => $posting->id, 'max_score' => 20]);
    $question = $test->interviewQuestions()->create(['label' => 'Expérience', 'max_score' => 10, 'position' => 0]);
    $application = dossier($posting, S::Convoque);
    $participation = TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $application->id, 'convoked_at' => now()]);
    $declarer = fn (User $u, bool $conflit) => $this->actingAs($u)->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => $conflit]]]);

    foreach ([[$ami, 10], [$neutre, 2]] as [$membre, $note]) {
        $declarer($membre, false);
        $this->post("/interne/epreuves/{$test->id}/entretien/{$application->id}", ['scores' => [$question->id => ['score' => $note]]]);
    }
    expect($participation->fresh()->score)->toBe(12.0);

    $declarer($ami, true);
    expect($participation->fresh()->score)->toBe(4.0);

    $declarer($neutre, true);
    expect($participation->fresh()->score)->toBeNull();
});

// ---------------------------------------------------------------- Rapport à jour

it('refuse de valider un rapport si une note a changé depuis sa génération', function () {
    ['posting' => $posting, 'apps' => $apps, 'tests' => $tests, 'report' => $report] = concoursAvecRapport();
    $this->put("/interne/epreuves/{$tests[0]->id}/notes", ['results' => [$apps['Afi']->id => ['score' => 2]]]);

    $drh = drh();
    $this->actingAs($drh)->post("/interne/rapports/{$report->id}/valider")->assertSessionHas('error');
    expect($posting->fresh()->status)->toBe(P::Deliberation)->and($report->fresh()->validated_at)->toBeNull();

    $this->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Classement mis à jour.']);
    $this->post('/interne/rapports/'.FinalReport::query()->max('id').'/valider')->assertSessionHas('success');
    expect($posting->fresh()->status)->toBe(P::Termine);
});

it('refuse de valider un rapport si une règle de calcul a changé, et l\'accepte si rien n\'a bougé', function () {
    ['posting' => $posting, 'tests' => $tests, 'report' => $report] = concoursAvecRapport();
    $this->actingAs(drh())->put("/interne/epreuves/{$tests[0]->id}", donneesEpreuve($tests[0], ['weight' => 3, 'rules_reason' => 'Erreur de saisie']))->assertSessionHas('success');
    $this->post("/interne/rapports/{$report->id}/valider")->assertSessionHas('error');

    $this->put("/interne/epreuves/{$tests[0]->id}", donneesEpreuve($tests[0], ['weight' => 1, 'rules_reason' => 'Retour à la règle annoncée']));
    $this->post("/interne/rapports/{$report->id}/valider")->assertSessionHas('success');
    expect($posting->fresh()->status)->toBe(P::Termine);
});

// ---------------------------------------------------------------- Règles de calcul figées

it('fige les règles d\'une épreuve dès la première note : le RH ne peut plus y toucher', function () {
    ['posting' => $posting, 'tests' => $tests] = concours();
    $avant = classement($posting);
    $this->actingAs(rh());

    foreach ([['weight' => 10], ['eliminatory_threshold' => null], ['max_score' => 40]] as $changement) {
        $this->put("/interne/epreuves/{$tests[0]->id}", donneesEpreuve($tests[0], $changement + ['rules_reason' => 'Je voudrais']))->assertSessionHas('error');
    }
    expect(classement($posting))->toBe($avant);

    // Ce qui ne touche pas au calcul reste modifiable.
    $this->put("/interne/epreuves/{$tests[0]->id}", donneesEpreuve($tests[0], ['title' => 'Test écrit (salle B)']))->assertSessionHas('success');
    expect($tests[0]->fresh()->title)->toBe('Test écrit (salle B)');
});

it('laisse le DRH corriger une règle figée, avec un motif obligatoire et une trace avant / après', function () {
    ['tests' => $tests] = concours();
    $this->actingAs(drh());

    $this->put("/interne/epreuves/{$tests[0]->id}", donneesEpreuve($tests[0], ['weight' => 3]))->assertSessionHasErrors('rules_reason');
    expect($tests[0]->fresh()->weight)->toBe(1.0);

    $this->put("/interne/epreuves/{$tests[0]->id}", donneesEpreuve($tests[0], ['weight' => 3, 'rules_reason' => 'Poids annoncé : 3']))->assertSessionHas('success');
    expect($tests[0]->fresh()->weight)->toBe(3.0)
        ->and(AuditLog::query()->where('action', 'epreuve.regles')->first()->properties)
        ->toMatchArray(['motif' => 'Poids annoncé : 3', 'changements' => ['weight' => ['avant' => 1, 'apres' => 3]]]);
});

it('refuse un barème inférieur à une note déjà saisie, même au DRH', function () {
    ['tests' => $tests] = concours();
    $this->actingAs(drh())->put("/interne/epreuves/{$tests[0]->id}", donneesEpreuve($tests[0], ['max_score' => 10, 'rules_reason' => 'Test']))->assertSessionHas('error');
    expect($tests[0]->fresh()->max_score)->toBe(20.0);
});

it('laisse le RH régler librement les épreuves tant qu\'aucune note n\'existe', function () {
    $test = Test::factory()->create(['job_posting_id' => avis(P::Epreuves)->id]);
    $this->actingAs(rh())->put("/interne/epreuves/{$test->id}", donneesEpreuve($test, ['weight' => 5]))->assertSessionHas('success');
    expect($test->fresh()->weight)->toBe(5.0);
});

it('met un avis déjà noté à l\'abri d\'un changement des paramètres généraux', function () {
    ['posting' => $posting] = concours();
    $avant = classement($posting);
    Setting::put('poids_preselection', 100);
    Setting::put('poids_epreuves', 0);

    expect(classement($posting))->toBe($avant)
        ->and(avis()->setting('poids_preselection'))->toBe(100.0);
});

it('fige les poids et seuils de l\'avis dès la première note, sauf décision motivée du DRH', function () {
    ['posting' => $posting] = concours();
    $poids = ['settings' => ['poids_preselection' => 80, 'poids_epreuves' => 20]];

    $this->actingAs(rh())->put("/interne/avis/{$posting->id}", donneesAvis($posting, $poids))->assertSessionHas('error');
    $this->put("/interne/avis/{$posting->id}", donneesAvis($posting, ['title' => 'Intitulé corrigé']))->assertSessionHas('success');
    expect($posting->fresh()->setting('poids_preselection'))->toBe(30.0)->and($posting->fresh()->title)->toBe('Intitulé corrigé');

    $this->actingAs(drh())->put("/interne/avis/{$posting->id}", donneesAvis($posting, $poids))->assertSessionHasErrors('rules_reason');
    $this->put("/interne/avis/{$posting->id}", donneesAvis($posting, $poids + ['rules_reason' => 'Décision du comité de direction']))->assertSessionHas('success');
    expect($posting->fresh()->setting('poids_preselection'))->toBe(80.0)
        ->and(AuditLog::query()->where('action', 'avis.regles')->first()->properties['motif'])->toBe('Décision du comité de direction');
});

it('fige les règles quelle que soit la première note : saisie du RH, grille d\'entretien ou QCM', function (TestType $type) {
    $posting = avis(P::Epreuves);
    $test = Test::factory()->type($type)->create(['job_posting_id' => $posting->id, 'duration_minutes' => 20, 'scheduled_at' => now()->subHour()]);
    $application = dossier($posting, S::Convoque);
    TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $application->id, 'convoked_at' => now(), 'qcm_token' => 'jeton-gel']);

    if ($type === TestType::Ecrit) {
        $this->actingAs(rh())->put("/interne/epreuves/{$test->id}/notes", ['results' => [$application->id => ['score' => null]]]);
        expect($posting->fresh()->rules_locked_at)->toBeNull(); // Une ligne vide n'est pas une note.
        $this->put("/interne/epreuves/{$test->id}/notes", ['results' => [$application->id => ['score' => 12]]]);
    } elseif ($type === TestType::Entretien) {
        $question = $test->interviewQuestions()->create(['label' => 'Q', 'max_score' => 10, 'position' => 0]);
        $this->actingAs(membre($posting))->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => false]]]);
        $this->post("/interne/epreuves/{$test->id}/entretien/{$application->id}", ['scores' => [$question->id => ['score' => 7]]]);
    } else {
        $this->post('/qcm/jeton-gel/demarrer');
        $this->post('/qcm/jeton-gel/reponses', ['answers' => []]);
    }

    expect($posting->fresh()->rules_locked_at)->not->toBeNull()->and($posting->fresh()->settings)->toHaveKey('poids_preselection');
})->with([TestType::Ecrit, TestType::Entretien, TestType::Qcm]);

// ---------------------------------------------------------------- Avis sans épreuve

it('mène un avis sans épreuve jusqu\'au rapport validé', function () {
    [$posting] = avisAvecGrille();
    $membre = membre($posting);
    [$a, $b] = [dossier($posting, S::EnExamen), dossier($posting, S::EnExamen)];
    noter($membre, $a, true, 9, 5);
    noter($membre, $b, true, 8, 4);
    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/preselection/valider", ['selected' => [$a->id, $b->id]]);
    $this->post("/interne/avis/{$posting->id}/etape", ['status' => 'deliberation']);
    $this->post("/interne/avis/{$posting->id}/synthese/decisions", ['decisions' => [$a->id => 'retenu', $b->id => 'reserve']])->assertSessionHas('success');
    $this->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recrutement sur dossier.']);
    $this->actingAs(drh())->post('/interne/rapports/'.FinalReport::query()->max('id').'/valider')->assertSessionHas('success');

    expect($a->fresh()->status)->toBe(S::Retenu)->and($b->fresh()->reserve_rank)->toBe(1)
        ->and($posting->fresh()->status)->toBe(P::Termine);
});

it('refuse de retenir un présélectionné non convoqué quand l\'avis a des épreuves', function () {
    $posting = avis(P::Deliberation);
    Test::factory()->create(['job_posting_id' => $posting->id]);
    $application = dossier($posting, S::Preselectionne);

    $this->actingAs(rh())->post("/interne/dossiers/{$application->id}/statut", ['status' => 'retenu'])->assertSessionHas('error');
    $this->post("/interne/dossiers/{$application->id}/statut", ['status' => 'non_retenu'])->assertSessionHas('success');
});

// ---------------------------------------------------------------- Pièces et conflit d'intérêts

it('n\'ouvre les pièces à un membre qu\'après une déclaration sans conflit, et jusqu\'à la clôture', function () {
    $posting = avis(P::Preselection);
    $application = dossier($posting, S::EnExamen);
    Storage::disk('local')->put('candidats/cv.pdf', '%PDF-1.4');
    $document = Document::factory()->create(['path' => 'candidats/cv.pdf']);
    $application->documents()->attach($document->id);
    [$membre, $enConflit, $observateur] = [membre($posting), membre($posting), membre($posting, CommitteeRole::Observateur)];
    $ouvrir = fn (User $u) => $this->actingAs($u->fresh())->get("/interne/documents/{$document->id}");
    $declarer = fn (User $u, bool $conflit) => $this->actingAs($u)->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => $conflit]]]);

    $ouvrir($membre)->assertForbidden();
    $declarer($membre, false);
    $declarer($enConflit, true);
    $ouvrir($membre)->assertOk();
    $ouvrir($enConflit)->assertForbidden();
    $ouvrir($observateur)->assertOk();

    // Le même CV joint à un autre avis ne contourne pas le conflit.
    $autre = avis(P::Preselection);
    $second = dossier($autre, S::EnExamen);
    $second->documents()->attach($document->id);
    membre($autre, CommitteeRole::Membre, $enConflit);
    ConflictDeclaration::query()->create(['job_posting_id' => $autre->id, 'user_id' => $enConflit->id, 'application_id' => $second->id, 'has_conflict' => false, 'declared_at' => now()]);
    $ouvrir($enConflit)->assertForbidden();

    $posting->update(['status' => P::Termine]);
    $ouvrir($membre)->assertForbidden();
    $ouvrir($observateur)->assertForbidden();
    $ouvrir(rh())->assertOk();
});

// ---------------------------------------------------------------- Décisions au bon moment

it('refuse toute décision de recrutement hors de la délibération, à l\'unité comme en masse', function (P $etape) {
    $posting = avis($etape);
    $application = dossier($posting, S::Convoque);
    $this->actingAs(rh());

    foreach (['retenu', 'reserve'] as $statut) {
        $this->post("/interne/dossiers/{$application->id}/statut", ['status' => $statut])->assertSessionHas('error');
        $this->post("/interne/avis/{$posting->id}/dossiers/actions", ['ids' => [$application->id], 'status' => $statut])->assertSessionHas('error');
    }
    expect($application->fresh()->status)->toBe(S::Convoque);
})->with([P::Publie, P::Cloture, P::Preselection, P::Epreuves]);

it('ne laisse ni présélectionner avant la présélection, ni déclarer convoqué sans convocation', function () {
    $publie = avis();
    $application = dossier($publie, S::EnExamen);
    $epreuves = avis(P::Epreuves);
    $preselectionne = dossier($epreuves, S::Preselectionne);
    $this->actingAs(rh());

    $this->post("/interne/dossiers/{$application->id}/statut", ['status' => 'preselectionne'])->assertSessionHas('error');
    $this->post("/interne/dossiers/{$preselectionne->id}/statut", ['status' => 'convoque'])->assertSessionHas('error');
    $this->get("/interne/dossiers/{$preselectionne->id}")->assertInertia(fn ($p) => $p->where('transitions', fn ($t) => collect($t)->pluck('value')->sort()->values()->all() === ['desiste', 'en_examen', 'non_retenu']));
});

it('classe la liste de réserve même quand la décision est prise depuis les dossiers', function () {
    ['posting' => $posting, 'apps' => $apps] = concours();
    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/dossiers/actions", ['ids' => [$apps['Brice']->id, $apps['Afi']->id], 'status' => 'reserve']);
    expect($apps['Afi']->fresh()->reserve_rank)->toBe(1)->and($apps['Brice']->fresh()->reserve_rank)->toBe(2);

    $this->post("/interne/dossiers/{$apps['Afi']->id}/statut", ['status' => 'retenu']);
    expect($apps['Brice']->fresh()->reserve_rank)->toBe(1);
});

// ---------------------------------------------------------------- RH et comité : pas les deux à la fois

it('retire la gestion d\'un avis au RH ou au DRH qui l\'évalue', function () {
    [$posting] = avisAvecGrille();
    $application = dossier($posting, S::EnExamen);
    drh();

    foreach ([rh(), drh()] as $user) {
        membre($posting, CommitteeRole::Membre, $user);
        $this->actingAs($user->fresh());
        foreach (['', '/dossiers', '/preselection', '/synthese', '/rapports', '/comite'] as $page) {
            $this->get("/interne/avis/{$posting->id}{$page}")->assertForbidden();
        }
        $this->get("/interne/dossiers/{$application->id}")->assertForbidden();
        $this->post("/interne/dossiers/{$application->id}/statut", ['status' => 'preselectionne'])->assertForbidden();
        $this->post("/interne/avis/{$posting->id}/preselection/valider", ['selected' => [$application->id]])->assertForbidden();
        $this->get("/interne/avis/{$posting->id}/evaluation")->assertOk();
        $this->get('/interne/avis')->assertInertia(fn ($p) => $p->where('postings.data.0.can_open', false));
    }
    expect($application->fresh()->status)->toBe(S::EnExamen);
});

it('laisse le RH observateur gérer l\'avis : il ne note pas', function () {
    [$posting] = avisAvecGrille();
    $this->actingAs(membre($posting, CommitteeRole::Observateur, rh()))->get("/interne/avis/{$posting->id}/preselection")->assertOk();
});

it('empêche un RH de lever son propre conflit, même une fois sorti du comité', function () {
    [$posting] = avisAvecGrille();
    $application = dossier($posting, S::EnExamen);
    $rh = membre($posting, CommitteeRole::Membre, rh());
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/evaluation/conflits", ['declarations' => [$application->id => ['has_conflict' => true]]]);
    $conflit = ConflictDeclaration::query()->first();
    $lever = "/interne/avis/{$posting->id}/conflits/{$conflit->id}/lever";

    $this->post($lever, ['reason' => 'Tout va bien'])->assertForbidden();
    CommitteeMember::query()->where('user_id', $rh->id)->delete();
    $this->actingAs($rh->fresh())->post($lever, ['reason' => 'Tout va bien'])->assertForbidden();
    expect($conflit->fresh()->has_conflict)->toBeTrue();

    $this->actingAs(rh())->post($lever, ['reason' => 'Homonyme vérifié'])->assertSessionHas('success');
    $this->actingAs($rh->fresh())->get("/interne/avis/{$posting->id}")->assertOk();
});

it('n\'accepte pas dans le comité le dernier DRH libre : personne ne pourrait plus valider le rapport', function () {
    $posting = avis(P::Cloture);
    [$rh, $drh] = [rh(), drh()];
    $ajouter = fn (User $u) => $this->actingAs($rh)->post("/interne/avis/{$posting->id}/comite", ['user_id' => $u->id, 'role' => 'membre']);

    $ajouter($drh)->assertSessionHas('error');
    drh();
    $ajouter($drh)->assertSessionHas('success');
    // Un RH qui s'ajoute lui-même perd l'accès : il est renvoyé à la liste des avis.
    $ajouter($rh)->assertRedirect('/interne/avis')->assertSessionHas('success');
});

it('interdit au DRH évaluateur de valider le rapport', function () {
    ['posting' => $posting, 'report' => $report] = concoursAvecRapport();
    $this->actingAs(membre($posting, CommitteeRole::Membre, drh()))->post("/interne/rapports/{$report->id}/valider")->assertForbidden();
});
