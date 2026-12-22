<?php

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Models\JobPosting;
use App\Models\ScreeningCriterion;

function avisValide(array $overrides = []): array
{
    return array_merge([
        'title' => 'Comptable principal', 'type' => 'offre', 'contract_type' => 'cdi', 'location' => 'Cotonou', 'positions_count' => 1,
        'summary' => 'Tenue de la comptabilité des projets.', 'description' => "Missions :\n\n- Tenir la comptabilité\n- Préparer les rapports",
        'profile' => 'Bac+4 en comptabilité', 'opens_at' => now()->format('Y-m-d H:i'), 'closes_at' => now()->addDays(15)->format('Y-m-d H:i'),
    ], $overrides);
}

it('permet au RH de créer un avis avec ses questions spécifiques', function () {
    $this->actingAs(rh())->post('/interne/avis', avisValide(['questions' => [
        ['label' => 'Disposez-vous d\'un permis B ?', 'type' => 'oui_non', 'required' => true],
        ['label' => 'Niveau en anglais', 'type' => 'choix', 'options' => ['Débutant', 'Courant'], 'required' => false],
    ]]))->assertRedirect();

    $posting = JobPosting::query()->with('questions')->first();
    expect($posting->status)->toBe(PostingStatus::Brouillon)
        ->and($posting->reference)->toMatch('/^PSI-BJ-\d{4}-001$/')
        ->and($posting->slug)->toStartWith('comptable-principal-psi-bj-')
        ->and($posting->questions)->toHaveCount(2)
        ->and($posting->questions[1]->options)->toBe(['Débutant', 'Courant']);
});

it('réserve la gestion des avis aux RH et DRH', function () {
    $posting = avis();
    foreach ([manager(), agent(), admin()] as $user) {
        $this->actingAs($user)->get('/interne/avis')->assertForbidden();
        $this->actingAs($user)->post('/interne/avis', avisValide())->assertForbidden();
        $this->actingAs($user)->get("/interne/avis/{$posting->id}")->assertForbidden();
        $this->actingAs($user)->post("/interne/avis/{$posting->id}/etape", ['status' => 'cloture'])->assertForbidden();
    }
    $this->actingAs(drh())->get('/interne/avis')->assertOk();
});

it('exige deux choix pour une question à choix et des poids qui font 100 %', function () {
    $this->actingAs(rh())->post('/interne/avis', avisValide([
        'questions' => [['label' => 'Choix', 'type' => 'choix', 'options' => ['Un seul']]],
        'settings' => ['poids_preselection' => 40, 'poids_epreuves' => 70],
    ]))->assertSessionHasErrors(['questions.0.options', 'settings.poids_epreuves']);
});

it('met à jour un avis, ses questions et ses règles de calcul', function () {
    $posting = avis(PostingStatus::Brouillon);
    $q = $posting->questions()->create(['label' => 'Ancienne', 'type' => 'texte']);
    $posting->questions()->create(['label' => 'À retirer', 'type' => 'texte']);

    $this->actingAs(rh())->put("/interne/avis/{$posting->id}", avisValide([
        'questions' => [['id' => $q->id, 'label' => 'Reformulée', 'type' => 'texte']],
        'settings' => ['poids_preselection' => 40, 'poids_epreuves' => 60],
    ]))->assertRedirect();

    $posting->refresh();
    expect($posting->questions()->pluck('label')->all())->toBe(['Reformulée'])
        ->and($posting->setting('poids_preselection'))->toBe(40.0)
        ->and($posting->setting('seuil_preselection'))->toBe(60.0);
});

it('refuse de publier un avis sans date de clôture à venir', function () {
    $posting = avis(PostingStatus::Brouillon, ['closes_at' => now()->subDay()]);

    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/etape", ['status' => 'publie'])->assertSessionHas('error');
    expect($posting->fresh()->status)->toBe(PostingStatus::Brouillon);
});

it('publie un avis qui devient visible sur le portail', function () {
    $posting = avis(PostingStatus::Brouillon, ['published_at' => null]);
    $this->get("/avis/{$posting->slug}")->assertNotFound();

    $this->actingAs(drh())->post("/interne/avis/{$posting->id}/etape", ['status' => 'publie'])->assertSessionHas('success');

    expect($posting->fresh()->status)->toBe(PostingStatus::Publie)->and($posting->fresh()->published_at)->not->toBeNull();
    $this->get("/avis/{$posting->slug}")->assertOk();
});

it('refuse de sauter une étape ou de terminer un avis à la main', function () {
    $rh = rh();
    $publie = avis();
    $delib = avis(PostingStatus::Deliberation);

    $this->actingAs($rh)->post("/interne/avis/{$publie->id}/etape", ['status' => 'epreuves'])->assertSessionHas('error');
    $this->actingAs($rh)->post("/interne/avis/{$delib->id}/etape", ['status' => 'termine'])->assertSessionHas('error');
    expect($publie->fresh()->status)->toBe(PostingStatus::Publie)->and($delib->fresh()->status)->toBe(PostingStatus::Deliberation);
});

it('n\'ouvre la présélection que si la grille et le comité existent', function () {
    $rh = rh();
    $posting = avis(PostingStatus::Cloture);

    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/etape", ['status' => 'preselection'])->assertSessionHas('error');
    ScreeningCriterion::factory()->create(['job_posting_id' => $posting->id]);
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/etape", ['status' => 'preselection'])->assertSessionHas('error');
    expect($posting->fresh()->status)->toBe(PostingStatus::Cloture);
});

it('fait entrer tous les dossiers reçus en examen à l\'ouverture de la présélection', function () {
    $posting = avis(PostingStatus::Cloture);
    ScreeningCriterion::factory()->create(['job_posting_id' => $posting->id]);
    membre($posting);
    $recus = [dossier($posting), dossier($posting)];
    $desiste = dossier($posting, ApplicationStatus::Desiste);

    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/etape", ['status' => 'preselection'])->assertSessionHas('success');

    expect($recus[0]->fresh()->status)->toBe(ApplicationStatus::EnExamen)
        ->and($recus[1]->fresh()->statusLogs()->count())->toBe(1)
        ->and($desiste->fresh()->status)->toBe(ApplicationStatus::Desiste);
});

it('clôt automatiquement les avis échus par la tâche planifiée', function () {
    $echu = JobPosting::factory()->expired()->create();
    $ouvert = avis();

    $this->artisan('recrutement:cloturer-avis')->assertSuccessful();

    expect($echu->fresh()->status)->toBe(PostingStatus::Cloture)
        ->and($echu->fresh()->closed_at)->not->toBeNull()
        ->and($ouvert->fresh()->status)->toBe(PostingStatus::Publie);
});

it('interdit toute modification d\'un avis terminé', function () {
    $posting = avis(PostingStatus::Termine);
    $rh = rh();

    $this->actingAs($rh)->get("/interne/avis/{$posting->id}")->assertOk();
    $this->actingAs($rh)->put("/interne/avis/{$posting->id}", avisValide())->assertForbidden();
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/etape", ['status' => 'annule'])->assertForbidden();
});
