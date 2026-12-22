<?php

use App\Enums\PostingStatus;
use App\Enums\RequestStatus;
use App\Mail\TemplateMail;
use App\Models\JobPosting;
use App\Models\RecruitmentRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

function demandeValide(array $overrides = []): array
{
    return array_merge([
        'title' => 'Chargé(e) de suivi-évaluation', 'justification' => 'Nouveau projet de santé communautaire.',
        'budget_line' => 'PRJ-2026 / 6110', 'contract_type' => 'cdd', 'positions_count' => 2,
        'desired_start_date' => now()->addMonth()->format('Y-m-d'), 'location' => 'Parakou',
    ], $overrides);
}

it('permet à un manager de créer une demande en brouillon avec ses termes de référence', function () {
    Storage::fake('local');
    $manager = manager();

    $this->actingAs($manager)->post('/interne/demandes', demandeValide(['tor' => UploadedFile::fake()->create('tdr.pdf', 200, 'application/pdf')]))
        ->assertRedirect();

    $demande = RecruitmentRequest::query()->first();
    expect($demande->status)->toBe(RequestStatus::Brouillon)
        ->and($demande->user_id)->toBe($manager->id)
        ->and($demande->tor_name)->toBe('tdr.pdf');
    Storage::disk('local')->assertExists($demande->tor_path);
});

it('valide les champs obligatoires d\'une demande', function () {
    $this->actingAs(manager())->post('/interne/demandes', demandeValide(['title' => '', 'positions_count' => 0, 'contract_type' => 'autre']))
        ->assertSessionHasErrors(['title', 'positions_count', 'contract_type']);
});

it('refuse les demandes aux rôles qui n\'en gèrent pas', function () {
    foreach ([agent(), admin()] as $user) {
        $this->actingAs($user)->get('/interne/demandes')->assertForbidden();
        $this->actingAs($user)->post('/interne/demandes', demandeValide())->assertForbidden();
    }
});

it('ne montre à un manager que ses propres demandes', function () {
    $manager = manager();
    $sienne = RecruitmentRequest::factory()->create(['user_id' => $manager->id]);
    $autre = RecruitmentRequest::factory()->create();

    $this->actingAs($manager)->get('/interne/demandes')
        ->assertInertia(fn ($page) => $page->component('interne/demandes/Index')->has('requests.data', 1)->where('requests.data.0.id', $sienne->id));
    $this->actingAs($manager)->get("/interne/demandes/{$autre->id}")->assertForbidden();
    $this->actingAs($manager)->get("/interne/demandes/{$autre->id}/tdr")->assertForbidden();
});

it('soumet la demande et prévient le DRH par e-mail', function () {
    Mail::fake();
    $drh = drh();
    $demande = RecruitmentRequest::factory()->create();

    $this->actingAs($demande->user)->post("/interne/demandes/{$demande->id}/soumettre")->assertSessionHas('success');

    expect($demande->fresh()->status)->toBe(RequestStatus::Soumise);
    Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'demande_soumise' && $mail->hasTo($drh->email));
});

it('empêche de modifier une demande déjà soumise', function () {
    $demande = RecruitmentRequest::factory()->status(RequestStatus::Soumise)->create();

    $this->actingAs($demande->user)->put("/interne/demandes/{$demande->id}", demandeValide())->assertForbidden();
});

it('réserve la décision au DRH', function () {
    $demande = RecruitmentRequest::factory()->status(RequestStatus::Soumise)->create();

    $this->actingAs(rh())->post("/interne/demandes/{$demande->id}/decision", ['decision' => 'validee'])->assertForbidden();
    $this->actingAs($demande->user)->post("/interne/demandes/{$demande->id}/decision", ['decision' => 'validee'])->assertForbidden();
    expect($demande->fresh()->status)->toBe(RequestStatus::Soumise);
});

it('valide une demande et prévient le manager', function () {
    Mail::fake();
    $drh = drh();
    $demande = RecruitmentRequest::factory()->status(RequestStatus::Soumise)->create();

    $this->actingAs($drh)->post("/interne/demandes/{$demande->id}/decision", ['decision' => 'validee'])->assertSessionHas('success');

    expect($demande->fresh()->status)->toBe(RequestStatus::Validee)
        ->and($demande->fresh()->decided_by)->toBe($drh->id);
    Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'demande_validee' && $mail->hasTo($demande->user->email));
});

it('exige un motif pour rejeter et le communique au manager', function () {
    Mail::fake();
    $drh = drh();
    $demande = RecruitmentRequest::factory()->status(RequestStatus::Soumise)->create();

    $this->actingAs($drh)->post("/interne/demandes/{$demande->id}/decision", ['decision' => 'rejetee'])->assertSessionHasErrors('rejection_reason');
    $this->actingAs($drh)->post("/interne/demandes/{$demande->id}/decision", ['decision' => 'rejetee', 'rejection_reason' => 'Budget non confirmé']);

    expect($demande->fresh()->status)->toBe(RequestStatus::Rejetee)
        ->and($demande->fresh()->rejection_reason)->toBe('Budget non confirmé');
    Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'demande_rejetee' && $mail->data['motif'] === 'Budget non confirmé');
});

it('permet de corriger puis de soumettre à nouveau une demande rejetée', function () {
    $demande = RecruitmentRequest::factory()->status(RequestStatus::Rejetee)->create(['rejection_reason' => 'Incomplet']);

    $this->actingAs($demande->user)->put("/interne/demandes/{$demande->id}", demandeValide(['title' => 'Intitulé corrigé']))->assertRedirect();
    $this->actingAs($demande->user)->post("/interne/demandes/{$demande->id}/soumettre");

    expect($demande->fresh()->status)->toBe(RequestStatus::Soumise)
        ->and($demande->fresh()->title)->toBe('Intitulé corrigé')
        ->and($demande->fresh()->rejection_reason)->toBeNull();
});

it('transforme en un clic une demande validée en avis brouillon', function () {
    $demande = RecruitmentRequest::factory()->status(RequestStatus::Validee)->create(['contract_type' => 'consultance', 'positions_count' => 3]);

    $this->actingAs(rh())->post("/interne/demandes/{$demande->id}/avis")->assertRedirect();

    $posting = JobPosting::query()->first();
    expect($posting->status)->toBe(PostingStatus::Brouillon)
        ->and($posting->recruitment_request_id)->toBe($demande->id)
        ->and($posting->title)->toBe($demande->title)
        ->and($posting->type->value)->toBe('consultance')
        ->and($posting->positions_count)->toBe(3)
        ->and($posting->reference)->toMatch('/^PSI-BJ-\d{4}-\d{3}$/');
});

it('refuse de transformer une demande non validée, ou deux fois la même', function () {
    $rh = rh();
    $soumise = RecruitmentRequest::factory()->status(RequestStatus::Soumise)->create();
    $validee = RecruitmentRequest::factory()->status(RequestStatus::Validee)->create();

    $this->actingAs($rh)->post("/interne/demandes/{$soumise->id}/avis")->assertForbidden();
    $this->actingAs($rh)->post("/interne/demandes/{$validee->id}/avis")->assertRedirect();
    $this->actingAs($rh)->post("/interne/demandes/{$validee->id}/avis")->assertForbidden();
    $this->actingAs($validee->user)->post("/interne/demandes/{$validee->id}/avis")->assertForbidden();
    expect(JobPosting::query()->count())->toBe(1);
});
