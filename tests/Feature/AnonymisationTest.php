<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\PostingStatus;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\ScreeningCriterion;
use App\Models\ScreeningScore;
use App\Models\Setting;
use App\Models\TempUpload;
use App\Services\DuplicateDetector;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

/** Dossier d'un avis terminé, dont la dernière modification date de $months mois. */
function ancienDossier(int $months, S $status = S::NonRetenu, PostingStatus $posting = PostingStatus::Termine, array $attributes = []): Application
{
    $application = dossier(avis($posting), $status, ['first_name' => 'Hermann', 'last_name' => 'Gbaguidi', 'email' => 'hermann@exemple.bj', 'gender' => 'M', 'city' => 'Ouidah', 'motivation' => 'Texte personnel'] + $attributes);
    $application->forceFill(['updated_at' => now()->subMonths($months)])->saveQuietly();

    return $application;
}

it('anonymise après 24 mois les dossiers non retenus des avis terminés', function () {
    $application = ancienDossier(25);
    Storage::disk('local')->put('candidats/cv.pdf', 'x');
    $application->documents()->attach(Document::factory()->create(['path' => 'candidats/cv.pdf'])->id);
    $criterion = ScreeningCriterion::factory()->create(['job_posting_id' => $application->job_posting_id]);
    ScreeningScore::query()->create(['application_id' => $application->id, 'screening_criterion_id' => $criterion->id, 'user_id' => agent()->id, 'score' => 6]);

    $this->artisan('recrutement:anonymiser')->assertSuccessful();

    $application->refresh();
    expect($application->anonymized_at)->not->toBeNull()
        ->and($application->first_name)->toBe('Anonyme')
        ->and($application->last_name)->toBe('n° '.$application->id)
        ->and($application->email)->toBeNull()
        ->and($application->phone)->toBeNull()
        ->and($application->phone_normalized)->toBeNull()
        ->and($application->city)->toBeNull()
        ->and($application->motivation)->toBeNull()
        // Conservés pour les statistiques et l'intégrité du PV :
        ->and($application->gender->value)->toBe('M')
        ->and($application->status)->toBe(S::NonRetenu)
        ->and(ScreeningScore::query()->count())->toBe(1)
        ->and(Document::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'dossier.anonymisation')->count())->toBe(1);
    Storage::disk('local')->assertMissing('candidats/cv.pdf');
});

it('n\'anonymise ni les dossiers récents, ni les retenus, ni ceux d\'un avis encore en cours', function () {
    $recent = ancienDossier(23);
    $retenu = ancienDossier(30, S::Retenu);
    $enCours = ancienDossier(30, S::Ecarte, PostingStatus::Deliberation);

    $this->artisan('recrutement:anonymiser')->assertSuccessful();

    foreach ([$recent, $retenu, $enCours] as $application) {
        expect($application->fresh()->anonymized_at)->toBeNull()->and($application->fresh()->first_name)->toBe('Hermann');
    }
});

it('anonymise aussi les écartés, les désistés et la réserve non appelée', function () {
    $dossiers = [ancienDossier(25, S::Ecarte), ancienDossier(25, S::Desiste), ancienDossier(25, S::Reserve), ancienDossier(25, S::NonRetenu, PostingStatus::Annule)];

    $this->artisan('recrutement:anonymiser')->assertSuccessful();

    foreach ($dossiers as $application) {
        expect($application->fresh()->anonymized_at)->not->toBeNull();
    }
});

it('respecte la durée de conservation paramétrée par l\'administrateur', function () {
    $application = ancienDossier(13);

    $this->artisan('recrutement:anonymiser');
    expect($application->fresh()->anonymized_at)->toBeNull();

    Setting::put('duree_conservation_mois', 12);
    $this->artisan('recrutement:anonymiser');
    expect($application->fresh()->anonymized_at)->not->toBeNull();
});

it('garde le fichier qu\'un candidat conserve dans son profil ou qui sert à un autre dossier', function () {
    $candidate = candidat();
    Storage::disk('local')->put('candidats/profil.pdf', 'x');
    Storage::disk('local')->put('candidats/partage.pdf', 'x');
    $profil = Document::factory()->create(['path' => 'candidats/profil.pdf', 'candidate_id' => $candidate->id]);
    $partage = Document::factory()->create(['path' => 'candidats/partage.pdf']);
    $application = ancienDossier(25, S::NonRetenu, PostingStatus::Termine, ['candidate_id' => $candidate->id]);
    $application->documents()->attach([$profil->id, $partage->id]);
    dossier(avis(), S::Recue)->documents()->attach($partage->id);

    $this->artisan('recrutement:anonymiser');

    expect($application->fresh()->anonymized_at)->not->toBeNull()->and($application->documents()->count())->toBe(0)->and($application->fresh()->candidate_id)->toBeNull();
    Storage::disk('local')->assertExists('candidats/profil.pdf');
    Storage::disk('local')->assertExists('candidats/partage.pdf');
});

it('sort un dossier anonymisé de la détection des doublons et de l\'envoi des réponses', function () {
    $application = ancienDossier(25);
    $this->artisan('recrutement:anonymiser');

    expect(app(DuplicateDetector::class)->duplicatesOf($application->fresh()))->toHaveCount(0);
    $this->actingAs(rh())->get("/interne/dossiers/{$application->id}")->assertOk()->assertInertia(fn ($p) => $p->where('application.anonymized', true)->where('application.full_name', 'n° '.$application->id.' Anonyme'));
});

it('purge les fichiers provisoires de plus de 48 heures', function () {
    Storage::disk('local')->put('tmp/vieux.pdf', 'x');
    Storage::disk('local')->put('tmp/recent.pdf', 'x');
    $vieux = TempUpload::query()->create(['token' => 'a', 'path' => 'tmp/vieux.pdf', 'original_name' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 1]);
    $vieux->forceFill(['created_at' => now()->subHours(49)])->saveQuietly();
    TempUpload::query()->create(['token' => 'b', 'path' => 'tmp/recent.pdf', 'original_name' => 'b.pdf', 'mime' => 'application/pdf', 'size' => 1]);

    $this->artisan('recrutement:purger-televersements')->assertSuccessful();

    Storage::disk('local')->assertMissing('tmp/vieux.pdf');
    Storage::disk('local')->assertExists('tmp/recent.pdf');
    expect(TempUpload::query()->pluck('token')->all())->toBe(['b']);
});
