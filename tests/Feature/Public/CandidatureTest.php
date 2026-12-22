<?php

use App\Enums\ApplicationSource;
use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Mail\TemplateMail;
use App\Models\Application;
use App\Models\Document;
use App\Models\JobPosting;
use App\Models\TempUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
});

function candidature(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Sèdami', 'last_name' => 'Houngbédji', 'email' => 'Sedami.H@Exemple.bj', 'phone' => '+229 01 96 22 33 44',
        'gender' => 'F', 'city' => 'Abomey-Calavi', 'nationality' => 'Béninoise', 'motivation' => 'Très motivée.',
        'consent' => true, 'site_web' => '',
    ], $overrides);
}

it('affiche le formulaire pour un avis ouvert et le refuse pour un avis clos', function () {
    $ouvert = avis();
    $clos = avis(PostingStatus::Cloture);

    $this->get("/avis/{$ouvert->slug}/postuler")->assertOk()->assertInertia(fn ($page) => $page->component('public/Postuler')->where('profile', null));
    $this->get("/avis/{$clos->slug}/postuler")->assertRedirect("/avis/{$clos->slug}");
});

it('accepte un fichier autorisé et le range sur le disque privé', function () {
    $token = televerser();

    $temp = TempUpload::query()->firstWhere('token', $token);
    expect($temp->original_name)->toBe('cv.pdf')->and($temp->path)->toStartWith('tmp/');
    Storage::disk('local')->assertExists($temp->path);
});

it('refuse un type de fichier interdit ou un fichier trop lourd', function (string $name, string $mime, int $kb) {
    $this->postJson('/televersements', ['file' => UploadedFile::fake()->create($name, $kb, $mime)])
        ->assertStatus(422)->assertJsonValidationErrors('file');
    expect(TempUpload::query()->count())->toBe(0);
})->with([
    'exécutable' => ['virus.exe', 'application/x-msdownload', 100],
    'script php' => ['shell.php', 'application/x-php', 10],
    'page html' => ['page.html', 'text/html', 10],
    'trop lourd' => ['gros.pdf', 'application/pdf', 6000],
]);

it('limite le nombre de téléversements par minute', function () {
    foreach (range(1, 30) as $i) {
        $this->postJson('/televersements', []);
    }
    $this->postJson('/televersements', [])->assertStatus(429);
});

it('enregistre une candidature sans compte, avec CV, consentement, source et accusé de réception', function () {
    $posting = avis();
    $token = televerser();

    $response = $this->post("/avis/{$posting->slug}/postuler", candidature(['documents' => [['token' => $token, 'type' => 'cv']]]));

    $application = Application::query()->with('documents')->first();
    $response->assertRedirect(route('suivi.show', [$application->reference, $application->tracking_token]));
    expect($application->status)->toBe(ApplicationStatus::Recue)
        ->and($application->source)->toBe(ApplicationSource::EnLigne)
        ->and($application->candidate_id)->toBeNull()
        ->and($application->email)->toBe('sedami.h@exemple.bj')
        ->and($application->phone_normalized)->toBe('0196223344')
        ->and($application->consent_at)->not->toBeNull()
        ->and($application->documents)->toHaveCount(1)
        ->and($application->documents[0]->path)->toStartWith('candidats/')
        ->and($application->statusLogs()->count())->toBe(1)
        ->and(TempUpload::query()->count())->toBe(0);
    Storage::disk('local')->assertExists($application->documents[0]->path);
    Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'candidature_recue'
        && $mail->hasTo('sedami.h@exemple.bj') && str_contains($mail->data['lien'], $application->tracking_token));
});

it('valide l\'identité, le consentement et la présence du CV', function () {
    $posting = avis();

    $this->post("/avis/{$posting->slug}/postuler", candidature(['first_name' => '', 'email' => 'x', 'phone' => 'abc', 'city' => '', 'consent' => false]))
        ->assertSessionHasErrors(['first_name', 'email', 'phone', 'city', 'consent']);
    $this->post("/avis/{$posting->slug}/postuler", candidature())->assertSessionHas('error');
    expect(Application::query()->count())->toBe(0);
});

it('bloque les robots et limite les dépôts par minute', function () {
    $posting = avis();
    $this->post("/avis/{$posting->slug}/postuler", candidature(['site_web' => 'spam']))->assertStatus(422);

    foreach (range(1, 6) as $i) {
        $this->post("/avis/{$posting->slug}/postuler", candidature(['consent' => false]));
    }
    $this->post("/avis/{$posting->slug}/postuler", candidature())->assertStatus(429);
});

it('refuse une seconde candidature avec la même adresse sur le même avis', function () {
    $posting = avis();
    $this->post("/avis/{$posting->slug}/postuler", candidature(['documents' => [['token' => televerser(), 'type' => 'cv']]]));

    $this->post("/avis/{$posting->slug}/postuler", candidature(['documents' => [['token' => televerser(), 'type' => 'cv']]]))->assertSessionHas('error');
    expect($posting->applications()->count())->toBe(1);
});

it('refuse toute candidature sur un avis clos ou échu', function () {
    foreach ([avis(PostingStatus::Cloture), JobPosting::factory()->expired()->create()] as $posting) {
        $this->post("/avis/{$posting->slug}/postuler", candidature(['documents' => [['token' => televerser(), 'type' => 'cv']]]))->assertSessionHas('error');
    }
    expect(Application::query()->count())->toBe(0);
});

it('contrôle et enregistre les réponses aux questions de l\'avis, fichier compris', function () {
    $posting = avis();
    $permis = $posting->questions()->create(['label' => 'Permis B ?', 'type' => 'oui_non', 'required' => true]);
    $niveau = $posting->questions()->create(['label' => 'Anglais', 'type' => 'choix', 'options' => ['Débutant', 'Courant']]);
    $attestation = $posting->questions()->create(['label' => 'Attestation', 'type' => 'fichier']);
    $base = fn () => candidature(['documents' => [['token' => televerser(), 'type' => 'cv']]]);

    $this->post("/avis/{$posting->slug}/postuler", $base() + ['answers' => [$niveau->id => 'Bilingue']])
        ->assertSessionHasErrors(["answers.{$permis->id}", "answers.{$niveau->id}"]);

    $this->post("/avis/{$posting->slug}/postuler", $base() + ['answers' => [$permis->id => 'oui', $niveau->id => 'Courant', $attestation->id => televerser('attestation.png', 'image/png')]])
        ->assertSessionHasNoErrors();

    $application = Application::query()->with(['answers', 'documents'])->first();
    expect($application->answers)->toHaveCount(3)
        ->and($application->answers->firstWhere('posting_question_id', $permis->id)->value)->toBe('oui')
        ->and($application->answers->firstWhere('posting_question_id', $attestation->id)->document_id)->not->toBeNull()
        ->and($application->documents)->toHaveCount(2);
});

it('permet à un candidat connecté de postuler avec son profil et ses pièces déjà enregistrées', function () {
    $candidate = candidat(['first_name' => 'Koffi', 'last_name' => 'Zinsou']);
    $candidate->educations()->create(['degree' => 'Master', 'institution' => 'UAC', 'year' => 2020]);
    $cv = Document::factory()->create(['candidate_id' => $candidate->id]);
    $posting = avis();

    $this->actingAs($candidate, 'candidate')
        ->post("/avis/{$posting->slug}/postuler", ['document_ids' => [$cv->id], 'consent' => true])
        ->assertRedirect('/candidat');

    $application = Application::query()->with('documents')->first();
    expect($application->candidate_id)->toBe($candidate->id)
        ->and($application->full_name)->toBe('Zinsou Koffi')
        ->and($application->email)->toBe($candidate->email)
        ->and($application->profile_snapshot['educations'][0]['degree'])->toBe('Master')
        ->and($application->documents->pluck('id')->all())->toBe([$cv->id])
        ->and(Document::query()->count())->toBe(1);
    Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->data['lien'] === route('candidat.tableau'));
});

it('ignore une pièce qui appartient à un autre candidat', function () {
    $autre = Document::factory()->create(['candidate_id' => candidat()->id]);
    $posting = avis();

    $this->actingAs(candidat(), 'candidate')
        ->post("/avis/{$posting->slug}/postuler", ['document_ids' => [$autre->id], 'consent' => true])
        ->assertSessionHas('error');
    expect(Application::query()->count())->toBe(0);
});

it('ne montre au candidat que le statut public sur la page de suivi', function () {
    $application = dossier(avis(PostingStatus::Preselection), ApplicationStatus::Ecarte);

    $this->get(route('suivi.show', [$application->reference, $application->tracking_token]))->assertOk()
        ->assertInertia(fn ($page) => $page->component('public/Suivi')
            ->where('application.status', 'en_cours')
            ->where('application.status_label', 'En cours d\'examen')
            ->missing('application.reserve_rank')
            ->missing('application.scores'))
        ->assertDontSee('ecarte')->assertDontSee('Écarté');
});

it('refuse l\'accès au suivi avec un mauvais jeton', function () {
    $application = dossier(avis());
    $this->get("/suivi/{$application->reference}/mauvais-jeton")->assertNotFound();
    $this->post("/suivi/{$application->reference}/mauvais-jeton/desistement")->assertNotFound();
});

it('permet de se désister sans compte grâce au lien personnel', function () {
    $application = dossier(avis());

    $this->post(route('suivi.withdraw', [$application->reference, $application->tracking_token]))->assertSessionHas('success');

    expect($application->fresh()->status)->toBe(ApplicationStatus::Desiste)
        ->and($application->statusLogs()->first()->actor)->toBe('Candidat');
});

it('ne rend aucun fichier candidat accessible par une adresse publique', function () {
    $posting = avis();
    $this->post("/avis/{$posting->slug}/postuler", candidature(['documents' => [['token' => televerser(), 'type' => 'cv']]]));
    $document = Document::query()->first();

    expect(config('filesystems.disks.local.root'))->toBe(storage_path('app/private'))
        ->and(config('filesystems.disks.local.url'))->toBeNull();
    $this->get('/storage/'.$document->path)->assertNotFound();
    $this->get('/'.$document->path)->assertNotFound();
});
