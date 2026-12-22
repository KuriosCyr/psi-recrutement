<?php

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Models\Application;
use App\Models\Candidate;
use App\Models\Document;
use App\Models\Test;
use App\Models\TestParticipation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

it('liste les candidatures du candidat avec leur statut public et ses convocations', function () {
    $candidate = candidat();
    $posting = avis(PostingStatus::Epreuves);
    $application = dossier($posting, ApplicationStatus::Convoque, ['candidate_id' => $candidate->id]);
    $test = Test::factory()->create(['job_posting_id' => $posting->id, 'title' => 'Test écrit']);
    TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => $application->id, 'convoked_at' => now(), 'score' => 12]);
    dossier($posting, ApplicationStatus::Recue, ['candidate_id' => candidat()->id]);

    $this->actingAs($candidate, 'candidate')->get('/candidat')->assertOk()
        ->assertInertia(fn ($page) => $page->component('candidat/Tableau')
            ->has('applications', 1)
            ->where('applications.0.status', 'convoque')
            ->where('applications.0.convocations.0.title', 'Test écrit')
            ->missing('applications.0.convocations.0.score'));
});

it('ne révèle jamais le statut interne ni les notes au candidat', function () {
    $candidate = candidat();
    foreach ([ApplicationStatus::Ecarte, ApplicationStatus::Preselectionne, ApplicationStatus::Reserve, ApplicationStatus::NonRetenu] as $status) {
        dossier(avis(PostingStatus::Deliberation), $status, ['candidate_id' => $candidate->id, 'reserve_rank' => 1]);
    }

    $html = $this->actingAs($candidate, 'candidate')->get('/candidat')->assertOk()->getContent();
    foreach (['ecarte', 'preselectionne', 'non_retenu', 'reserve_rank', 'Liste de r', 'Non retenu'] as $secret) {
        expect($html)->not->toContain($secret);
    }
});

it('permet au candidat de se désister de sa propre candidature seulement', function () {
    $candidate = candidat();
    $sienne = dossier(avis(), ApplicationStatus::Recue, ['candidate_id' => $candidate->id]);
    $autre = dossier(avis(), ApplicationStatus::Recue, ['candidate_id' => candidat()->id]);

    $this->actingAs($candidate, 'candidate')->post("/candidat/candidatures/{$sienne->id}/desistement")->assertSessionHas('success');
    $this->actingAs($candidate, 'candidate')->post("/candidat/candidatures/{$autre->id}/desistement")->assertNotFound();

    expect($sienne->fresh()->status)->toBe(ApplicationStatus::Desiste)
        ->and($sienne->fresh()->withdrawn_at)->not->toBeNull()
        ->and($autre->fresh()->status)->toBe(ApplicationStatus::Recue);
});

it('refuse le désistement une fois l\'avis terminé', function () {
    $candidate = candidat();
    $application = dossier(avis(PostingStatus::Termine), ApplicationStatus::Reserve, ['candidate_id' => $candidate->id]);

    $this->actingAs($candidate, 'candidate')->post("/candidat/candidatures/{$application->id}/desistement")->assertSessionHas('error');
    expect($application->fresh()->status)->toBe(ApplicationStatus::Reserve);
});

it('met à jour le profil et valide les champs', function () {
    $candidate = candidat();

    $this->actingAs($candidate, 'candidate')->put('/candidat/profil', ['first_name' => 'Aïcha', 'last_name' => 'Idrissou', 'phone' => '+229 01 66 10 20 30', 'gender' => 'F', 'city' => 'Parakou'])
        ->assertSessionHas('success');
    $this->actingAs($candidate, 'candidate')->put('/candidat/profil', ['first_name' => '', 'last_name' => 'X', 'phone' => 'abc'])
        ->assertSessionHasErrors(['first_name', 'phone']);

    expect($candidate->fresh()->full_name)->toBe('Aïcha Idrissou')->and($candidate->fresh()->city)->toBe('Parakou');
});

it('ajoute et supprime diplômes, expériences et langues du profil', function () {
    $candidate = candidat();
    $this->actingAs($candidate, 'candidate');

    $this->post('/candidat/profil/diplomes', ['degree' => 'Master', 'field' => 'Santé publique', 'institution' => 'IRSP Ouidah', 'year' => 2021])->assertSessionHas('success');
    $this->post('/candidat/profil/experiences', ['title' => 'Superviseur', 'employer' => 'ONG Racines', 'start_date' => '2021-03-01'])->assertSessionHas('success');
    $this->post('/candidat/profil/langues', ['language' => 'Fon', 'level' => 'natif'])->assertSessionHas('success');
    $this->post('/candidat/profil/experiences', ['title' => 'X', 'employer' => 'Y', 'start_date' => '2022-01-01', 'end_date' => '2021-01-01'])->assertSessionHasErrors('end_date');
    $this->post('/candidat/profil/autre', [])->assertNotFound();

    expect($candidate->educations()->count())->toBe(1)->and($candidate->experiences()->count())->toBe(1)->and($candidate->languages()->count())->toBe(1);

    $this->delete('/candidat/profil/diplomes/'.$candidate->educations()->first()->id)->assertSessionHas('success');
    expect($candidate->educations()->count())->toBe(0);
});

it('empêche de supprimer une ligne du profil d\'un autre candidat', function () {
    $autre = candidat();
    $education = $autre->educations()->create(['degree' => 'Licence', 'institution' => 'UAC']);

    $this->actingAs(candidat(), 'candidate')->delete("/candidat/profil/diplomes/{$education->id}")->assertNotFound();
    expect($autre->educations()->count())->toBe(1);
});

it('ajoute un document au profil et ne le sert qu\'à son propriétaire', function () {
    $candidate = candidat();
    $token = $this->actingAs($candidate, 'candidate')->postJson('/televersements', ['file' => UploadedFile::fake()->create('diplome.pdf', 100, 'application/pdf')])->json('token');

    $this->post('/candidat/profil/documents', ['token' => $token, 'type' => 'diplome'])->assertSessionHas('success');
    $document = $candidate->documents()->first();

    expect($document->type->value)->toBe('diplome');
    $this->get("/candidat/profil/documents/{$document->id}")->assertOk();
    $this->actingAs(candidat(), 'candidate')->get("/candidat/profil/documents/{$document->id}")->assertNotFound();
    $this->actingAs(candidat(), 'candidate')->delete("/candidat/profil/documents/{$document->id}")->assertNotFound();
});

it('efface le fichier retiré du profil, sauf s\'il est rattaché à une candidature', function () {
    $candidate = candidat();
    Storage::disk('local')->put('candidats/libre.pdf', 'x');
    Storage::disk('local')->put('candidats/utilise.pdf', 'x');
    $libre = Document::factory()->create(['candidate_id' => $candidate->id, 'path' => 'candidats/libre.pdf']);
    $utilise = Document::factory()->create(['candidate_id' => $candidate->id, 'path' => 'candidats/utilise.pdf']);
    dossier(avis(), ApplicationStatus::Recue, ['candidate_id' => $candidate->id])->documents()->attach($utilise->id);

    $this->actingAs($candidate, 'candidate')->delete("/candidat/profil/documents/{$libre->id}");
    $this->actingAs($candidate, 'candidate')->delete("/candidat/profil/documents/{$utilise->id}");

    Storage::disk('local')->assertMissing('candidats/libre.pdf');
    Storage::disk('local')->assertExists('candidats/utilise.pdf');
    expect(Document::query()->find($libre->id))->toBeNull()
        ->and($utilise->fresh()->candidate_id)->toBeNull();
});

it('permet au candidat de télécharger toutes ses données', function () {
    $candidate = candidat(['first_name' => 'Gildas']);
    $candidate->languages()->create(['language' => 'Français', 'level' => 'courant']);
    dossier(avis(PostingStatus::Preselection, ['title' => 'Logisticien']), ApplicationStatus::Ecarte, ['candidate_id' => $candidate->id]);

    $response = $this->actingAs($candidate, 'candidate')->get('/candidat/donnees/export')->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('attachment');
    expect($response->json('compte.first_name'))->toBe('Gildas')
        ->and($response->json('compte.consentement_le'))->not->toBeNull()
        ->and($response->json('langues.0.langue'))->toBe('Français')
        ->and($response->json('candidatures.0.avis'))->toBe('Logisticien')
        ->and($response->json('candidatures.0.statut'))->toBe('En cours d\'examen');
});

it('exige le mot de passe pour supprimer le compte', function () {
    $candidate = candidat();

    $this->actingAs($candidate, 'candidate')->delete('/candidat/compte', ['password' => 'faux'])->assertSessionHasErrors('password');
    expect(Candidate::query()->count())->toBe(1);
});

it('supprime le compte : profil et pièces effacés, candidatures retirées et anonymisées', function () {
    $candidate = candidat(['first_name' => 'Rodrigue', 'last_name' => 'Tossou']);
    $candidate->educations()->create(['degree' => 'BTS', 'institution' => 'ESGIS']);
    Storage::disk('local')->put('candidats/cv.pdf', 'x');
    $cv = Document::factory()->create(['candidate_id' => $candidate->id, 'path' => 'candidats/cv.pdf']);
    $enCours = dossier(avis(PostingStatus::Preselection), ApplicationStatus::EnExamen, ['candidate_id' => $candidate->id, 'first_name' => 'Rodrigue', 'gender' => 'M']);
    $enCours->documents()->attach($cv->id);
    $retenu = dossier(avis(PostingStatus::Deliberation), ApplicationStatus::Retenu, ['candidate_id' => $candidate->id, 'first_name' => 'Rodrigue']);

    $this->actingAs($candidate, 'candidate')->delete('/candidat/compte', ['password' => 'password'])->assertRedirect('/');

    $this->assertGuest('candidate');
    $enCours->refresh();
    expect(Candidate::query()->count())->toBe(0)
        ->and($enCours->status)->toBe(ApplicationStatus::Desiste)
        ->and($enCours->anonymized_at)->not->toBeNull()
        ->and($enCours->first_name)->toBe('Anonyme')
        ->and($enCours->email)->toBeNull()
        ->and($enCours->gender->value)->toBe('M')
        ->and(Document::query()->count())->toBe(0)
        ->and($retenu->fresh()->first_name)->toBe('Rodrigue')
        ->and($retenu->fresh()->candidate_id)->toBeNull();
    Storage::disk('local')->assertMissing('candidats/cv.pdf');
    expect(Application::query()->count())->toBe(2);
});
