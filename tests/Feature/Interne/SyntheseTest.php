<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\PostingStatus;
use App\Models\AuditLog;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;

it('classe les candidats avec les règles par défaut : 30 % présélection, 70 % épreuves, ex aequo, non classables', function () {
    ['posting' => $posting, 'apps' => $apps, 'tests' => [$ecrit]] = concours();

    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/synthese")->assertOk()
        ->assertInertia(fn ($p) => $p->component('interne/avis/Synthese')->has('rows', 5)
            // 1re : Afi
            ->where('rows.0.id', $apps['Afi']->id)->where('rows.0.rank', 1)->where('rows.0.screening', 93.33)->where('rows.0.tests_score', 76.67)->where('rows.0.final', 81.67)
            // 2es ex aequo : Brice et Dieudonné
            ->where('rows.1.id', $apps['Brice']->id)->where('rows.1.rank', 2)->where('rows.1.final', 78.67)
            ->where('rows.2.id', $apps['Dieudonné']->id)->where('rows.2.rank', 2)->where('rows.2.final', 78.67)
            // Non classables : pas de rang ni de note finale
            ->where('rows.3.id', $apps['Carine']->id)->where('rows.3.rank', null)->where('rows.3.final', null)->where('rows.3.classable', false)->where('rows.3.reasons', ['Test écrit'])
            ->where('rows.4.id', $apps['Eudes']->id)->where('rows.4.classable', false)->where("rows.4.tests.{$ecrit->id}.absent", true));
});

it('applique les poids propres à l\'avis', function () {
    ['posting' => $posting] = concours();
    $posting->update(['settings' => ['poids_preselection' => 50, 'poids_epreuves' => 50]]);

    // Afi : (93,33 + 76,67) ÷ 2 = 85 ; Brice : (60 + 86,67) ÷ 2 = 73,34
    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/synthese")
        ->assertInertia(fn ($p) => $p->where('rows.0.final', 85)->where('rows.1.final', 73.34)->where('settings.poids_preselection', 50));
});

it('ne classe pas un candidat dont une note d\'épreuve manque', function () {
    ['posting' => $posting, 'apps' => $apps, 'tests' => [, $entretien]] = concours();
    $entretien->participations()->where('application_id', $apps['Afi']->id)->update(['score' => null]);

    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/synthese")->assertInertia(fn ($p) => $p
        ->where('rows.0.id', $apps['Brice']->id)->where('rows.0.rank', 1)
        ->where('rows', fn ($rows) => collect($rows)->firstWhere('id', $apps['Afi']->id)['rank'] === null
            && collect($rows)->firstWhere('id', $apps['Afi']->id)['complete'] === false));
});

it('prend la note de présélection comme note finale quand l\'avis n\'a pas d\'épreuve', function () {
    [$posting] = avisAvecGrille();
    $member = membre($posting);
    $application = dossier($posting, S::EnExamen);
    noter($member, $application, true, 8, 4);   // (0,8×2 + 0,8×1) ÷ 3 = 80
    $application->update(['status' => S::Preselectionne]);

    $this->actingAs(rh())->get("/interne/avis/{$posting->id}/synthese")->assertInertia(fn ($p) => $p->where('rows.0.final', 80)->where('rows.0.rank', 1));
});

it('réserve la synthèse et les décisions aux RH et DRH', function () {
    ['posting' => $posting, 'apps' => $apps, 'members' => [$president]] = concours();

    foreach ([$president, manager(), admin()] as $user) {
        $this->actingAs($user)->get("/interne/avis/{$posting->id}/synthese")->assertForbidden();
        $this->actingAs($user)->post("/interne/avis/{$posting->id}/synthese/decisions", ['decisions' => [$apps['Afi']->id => 'retenu']])->assertForbidden();
    }
    expect($apps['Afi']->fresh()->status)->toBe(S::Convoque);
});

it('enregistre les décisions, classe la liste de réserve et journalise', function () {
    ['posting' => $posting, 'apps' => $apps] = concours();
    $rh = rh();

    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/synthese/decisions", ['decisions' => [
        $apps['Afi']->id => 'retenu', $apps['Dieudonné']->id => 'reserve', $apps['Brice']->id => 'reserve',
        $apps['Carine']->id => 'non_retenu', $apps['Eudes']->id => 'non_retenu',
    ]])->assertSessionHas('success');

    expect($apps['Afi']->fresh()->status)->toBe(S::Retenu)
        ->and($apps['Afi']->fresh()->decided_at)->not->toBeNull()
        // Ex aequo au classement : la réserve suit l'ordre du classement puis l'ordre alphabétique
        ->and($apps['Brice']->fresh()->reserve_rank)->toBe(1)
        ->and($apps['Dieudonné']->fresh()->reserve_rank)->toBe(2)
        ->and($apps['Carine']->fresh()->status)->toBe(S::NonRetenu)
        ->and($apps['Afi']->statusLogs()->first()->user_id)->toBe($rh->id)
        ->and(AuditLog::query()->where('action', 'dossier.statut')->count())->toBeGreaterThanOrEqual(5);
});

it('prévient quand il y a plus de retenus que de postes', function () {
    ['posting' => $posting, 'apps' => $apps] = concours();

    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/synthese/decisions", ['decisions' => [$apps['Afi']->id => 'retenu', $apps['Brice']->id => 'retenu']])
        ->assertSessionHas('success', fn ($m) => str_contains($m, 'Attention'));
});

it('refuse une décision hors délibération, une valeur inconnue, ou un retour sur refus sans motif', function () {
    ['posting' => $posting, 'apps' => $apps] = concours();
    $this->actingAs(rh());

    $this->post("/interne/avis/{$posting->id}/synthese/decisions", ['decisions' => [$apps['Afi']->id => 'convoque']])->assertSessionHasErrors("decisions.{$apps['Afi']->id}");
    $this->post("/interne/avis/{$posting->id}/synthese/decisions", ['decisions' => [$apps['Afi']->id => 'non_retenu']])->assertSessionHas('success');
    $this->post("/interne/avis/{$posting->id}/synthese/decisions", ['decisions' => [$apps['Afi']->id => 'retenu']])->assertSessionHas('error');
    expect($apps['Afi']->fresh()->status)->toBe(S::NonRetenu);
    $this->post("/interne/avis/{$posting->id}/synthese/decisions", ['decisions' => [$apps['Afi']->id => 'retenu'], 'reason' => 'Erreur de saisie'])->assertSessionHas('success');
    expect($apps['Afi']->fresh()->status)->toBe(S::Retenu);

    $posting->update(['status' => PostingStatus::Epreuves]);
    $this->post("/interne/avis/{$posting->id}/synthese/decisions", ['decisions' => [$apps['Brice']->id => 'retenu']])->assertSessionHas('error');
    expect($apps['Brice']->fresh()->status)->toBe(S::Convoque);
});

it('exporte le candidat retenu en JSON avec sa fiche, ses résultats et ses pièces', function () {
    Storage::fake('local');
    ['posting' => $posting, 'apps' => $apps] = concours();
    Storage::disk('local')->put('candidats/cv.pdf', '%PDF-contenu');
    $apps['Afi']->documents()->attach(Document::factory()->create(['path' => 'candidats/cv.pdf'])->id);
    $apps['Afi']->update(['status' => S::Retenu, 'profile_snapshot' => ['educations' => [['degree' => 'Master', 'institution' => 'UAC']], 'experiences' => [], 'languages' => []]]);

    $response = $this->actingAs(rh())->get("/interne/dossiers/{$apps['Afi']->id}/export-sirh.json")->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('attachment')
        ->and($response->json('candidat.prenoms'))->toBe('Afi')
        ->and($response->json('poste.reference_avis'))->toBe($posting->reference)
        ->and($response->json('resultats.rang'))->toBe(1)
        ->and($response->json('resultats.note_finale'))->toBe(81.67)
        ->and($response->json('parcours.educations.0.degree'))->toBe('Master')
        ->and(base64_decode($response->json('pieces.0.contenu_base64')))->toBe('%PDF-contenu')
        ->and(AuditLog::query()->where('action', 'dossier.export_sirh')->count())->toBe(1);
});

it('exporte le candidat retenu en Excel et refuse l\'export des autres dossiers', function () {
    ['apps' => $apps] = concours();
    $apps['Afi']->update(['status' => S::Retenu]);
    $this->actingAs(drh());

    expect($this->get("/interne/dossiers/{$apps['Afi']->id}/export-sirh.xlsx")->assertOk()->headers->get('content-type'))->toContain('spreadsheetml');
    $this->get("/interne/dossiers/{$apps['Brice']->id}/export-sirh.json")->assertNotFound();
    $this->get("/interne/dossiers/{$apps['Brice']->id}/export-sirh.xlsx")->assertNotFound();
    $this->actingAs(manager())->get("/interne/dossiers/{$apps['Afi']->id}/export-sirh.json")->assertForbidden();
});
