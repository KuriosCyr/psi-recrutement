<?php

use App\Enums\ApplicationSource;
use App\Enums\ApplicationStatus as S;
use App\Enums\PostingStatus;
use App\Models\Application;
use App\Models\Document;
use App\Services\ScreeningService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(fn () => Storage::fake('local'));

it('liste les dossiers d\'un avis avec filtres, recherche et tri', function () {
    $posting = avis(PostingStatus::Preselection);
    $a = dossier($posting, S::EnExamen, ['last_name' => 'Zinsou', 'first_name' => 'Afi', 'gender' => 'F', 'source' => 'papier']);
    $b = dossier($posting, S::Ecarte, ['last_name' => 'Adjovi', 'first_name' => 'Brice', 'gender' => 'M', 'email' => 'brice.adjovi@exemple.bj']);
    dossier(avis(), S::EnExamen);
    $this->actingAs(rh());

    $this->get("/interne/avis/{$posting->id}/dossiers")->assertOk()->assertInertia(fn ($p) => $p->component('interne/dossiers/Index')->has('applications.data', 2));
    $this->get("/interne/avis/{$posting->id}/dossiers?statut=ecarte")->assertInertia(fn ($p) => $p->has('applications.data', 1)->where('applications.data.0.id', $b->id));
    $this->get("/interne/avis/{$posting->id}/dossiers?source=papier")->assertInertia(fn ($p) => $p->where('applications.data.0.id', $a->id)->has('applications.data', 1));
    $this->get("/interne/avis/{$posting->id}/dossiers?genre=F")->assertInertia(fn ($p) => $p->has('applications.data', 1));
    $this->get("/interne/avis/{$posting->id}/dossiers?q=brice.adjovi")->assertInertia(fn ($p) => $p->where('applications.data.0.id', $b->id));
    $this->get("/interne/avis/{$posting->id}/dossiers?tri=nom&sens=asc")->assertInertia(fn ($p) => $p->where('applications.data.0.id', $b->id)->where('applications.data.1.id', $a->id));
    $this->get("/interne/avis/{$posting->id}/dossiers?tri=nom&sens=desc")->assertInertia(fn ($p) => $p->where('applications.data.0.id', $a->id));
});

it('réserve la liste et la fiche des dossiers aux RH et DRH', function () {
    $posting = avis(PostingStatus::Preselection);
    $application = dossier($posting);

    foreach ([manager(), agent(), admin(), membre($posting)] as $user) {
        $this->actingAs($user)->get("/interne/avis/{$posting->id}/dossiers")->assertForbidden();
        $this->actingAs($user)->get("/interne/dossiers/{$application->id}")->assertForbidden();
        $this->actingAs($user)->get("/interne/avis/{$posting->id}/dossiers/export")->assertForbidden();
        $this->actingAs($user)->post("/interne/dossiers/{$application->id}/statut", ['status' => 'en_examen'])->assertForbidden();
    }
    $this->actingAs(drh())->get("/interne/dossiers/{$application->id}")->assertOk();
});

it('signale les doublons : même e-mail ou même téléphone écrit autrement', function () {
    $posting = avis();
    $original = dossier($posting, S::Recue, ['email' => 'koffi@exemple.bj', 'phone' => '+229 01 97 00 11 22']);
    $memeEmail = dossier($posting, S::Recue, ['email' => 'KOFFI@exemple.bj', 'phone' => '+229 01 66 99 88 77']);
    $memeTel = dossier($posting, S::Recue, ['email' => 'autre@exemple.bj', 'phone' => '01 97 00 11 22', 'source' => 'papier']);
    $unique = dossier($posting);
    dossier(avis(), S::Recue, ['email' => 'koffi@exemple.bj']);
    $this->actingAs(rh());

    $this->get("/interne/avis/{$posting->id}/dossiers?doublons=1")->assertInertia(fn ($p) => $p->has('applications.data', 3)->where('duplicatesCount', 3));
    $this->get("/interne/avis/{$posting->id}/dossiers?q={$unique->reference}")->assertInertia(fn ($p) => $p->where('applications.data.0.duplicate', false));
    $this->get("/interne/dossiers/{$original->id}")->assertInertia(fn ($p) => $p->has('duplicates', 2)
        ->where('duplicates', fn ($d) => collect($d)->pluck('same', 'id')->all() == [$memeEmail->id => ['e-mail'], $memeTel->id => ['téléphone']]));
    $this->get("/interne/dossiers/{$unique->id}")->assertInertia(fn ($p) => $p->has('duplicates', 0));
});

it('permet au RH de saisir un dossier papier ou e-mail en traçant la source', function () {
    $posting = avis(PostingStatus::Cloture);
    $rh = rh();

    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/dossiers", [
        'first_name' => 'Pélagie', 'last_name' => 'Dossou', 'phone' => '+229 01 95 44 55 66', 'gender' => 'F', 'city' => 'Bohicon',
        'source' => 'papier', 'source_note' => 'Déposé au secrétariat le 12/03',
        'files' => [['file' => UploadedFile::fake()->create('cv-scan.pdf', 300, 'application/pdf'), 'type' => 'cv']],
    ])->assertRedirect();

    $application = Application::query()->with('documents')->first();
    expect($application->source)->toBe(ApplicationSource::Papier)
        ->and($application->source_note)->toBe('Déposé au secrétariat le 12/03')
        ->and($application->entered_by)->toBe($rh->id)
        ->and($application->consent_at)->toBeNull()
        ->and($application->statusLogs()->first()->actor)->toBe($rh->name)
        ->and($application->documents)->toHaveCount(1);
    Storage::disk('local')->assertExists($application->documents[0]->path);
});

it('exige un e-mail ou un téléphone et une source valide à la saisie', function () {
    $posting = avis();
    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/dossiers", ['first_name' => 'A', 'last_name' => 'B', 'source' => 'en_ligne'])
        ->assertSessionHasErrors(['email', 'phone', 'source']);
});

it('interdit la saisie aux non-RH et sur un avis terminé', function () {
    $data = ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@exemple.bj', 'source' => 'email'];
    $this->actingAs(manager())->post('/interne/avis/'.avis()->id.'/dossiers', $data)->assertForbidden();
    $this->actingAs(rh())->post('/interne/avis/'.avis(PostingStatus::Termine)->id.'/dossiers', $data)->assertForbidden();
    expect(Application::query()->count())->toBe(0);
});

it('change le statut d\'un dossier par la machine à états et refuse le reste', function () {
    $application = dossier(avis(PostingStatus::Preselection), S::EnExamen);
    $this->actingAs(rh());

    $this->post("/interne/dossiers/{$application->id}/statut", ['status' => 'retenu'])->assertSessionHas('error');
    $this->post("/interne/dossiers/{$application->id}/statut", ['status' => 'ecarte'])->assertSessionHas('error');
    $this->post("/interne/dossiers/{$application->id}/statut", ['status' => 'inconnu'])->assertSessionHasErrors('status');
    expect($application->fresh()->status)->toBe(S::EnExamen);

    $this->post("/interne/dossiers/{$application->id}/statut", ['status' => 'ecarte', 'reason' => 'Hors profil'])->assertSessionHas('success');
    expect($application->fresh()->status)->toBe(S::Ecarte);
    $this->get("/interne/dossiers/{$application->id}")->assertInertia(fn ($p) => $p->where('history.0.reason', 'Hors profil')->where('history.0.to', 'Écarté à la présélection'));
});

it('applique une action en masse et ignore les dossiers non éligibles ou d\'un autre avis', function () {
    [$posting] = avisAvecGrille();
    $ok = [dossier($posting, S::EnExamen), dossier($posting, S::EnExamen)];
    $membre = membre($posting);
    collect($ok)->each(fn ($a) => noter($membre, $a, true, 8, 4));
    $desiste = dossier($posting, S::Desiste);
    $ailleurs = dossier(avis(PostingStatus::Preselection), S::EnExamen);

    $this->actingAs(rh())->post("/interne/avis/{$posting->id}/dossiers/actions", [
        'ids' => [$ok[0]->id, $ok[1]->id, $desiste->id, $ailleurs->id], 'status' => 'preselectionne',
    ])->assertSessionHas('success', fn ($m) => str_contains($m, '2 dossier(s)') && str_contains($m, $desiste->reference));

    expect($ok[0]->fresh()->status)->toBe(S::Preselectionne)
        ->and($ok[1]->fresh()->status)->toBe(S::Preselectionne)
        ->and($desiste->fresh()->status)->toBe(S::Desiste)
        ->and($ailleurs->fresh()->status)->toBe(S::EnExamen);
});

it('exporte les dossiers en Excel sans laisser passer de formule', function () {
    $posting = avis();
    dossier($posting, S::Recue, ['last_name' => '=HYPERLINK("http://pirate")', 'first_name' => 'Test']);
    dossier($posting, S::Ecarte);

    $response = $this->actingAs(rh())->get("/interne/avis/{$posting->id}/dossiers/export")->assertOk();
    expect($response->headers->get('content-type'))->toContain('spreadsheetml');

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, $response->streamedContent());
    $sheet = IOFactory::load($path)->getActiveSheet();
    $rows = $sheet->toArray(null, false, false);
    unlink($path);

    expect($rows[0][0])->toBe('Dossier')->and($rows)->toHaveCount(3);
    $cell = collect(range(2, 3))->map(fn ($r) => $sheet->getCell("B{$r}"))->first(fn ($c) => str_starts_with((string) $c->getValue(), '='));
    expect($cell->getDataType())->toBe('s');
});

it('sert une pièce au RH dans la visionneuse et un fichier Word en téléchargement', function () {
    Storage::disk('local')->put('candidats/cv.pdf', '%PDF-1.4 test');
    Storage::disk('local')->put('candidats/lettre.docx', 'docx');
    $pdf = Document::factory()->create(['path' => 'candidats/cv.pdf']);
    $docx = Document::factory()->create(['path' => 'candidats/lettre.docx', 'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'original_name' => 'lettre.docx']);
    $this->actingAs(rh());

    $response = $this->get("/interne/documents/{$pdf->id}")->assertOk();
    expect($response->headers->get('content-disposition'))->toStartWith('inline')
        ->and($response->headers->get('x-content-type-options'))->toBe('nosniff');
    expect($this->get("/interne/documents/{$docx->id}")->headers->get('content-disposition'))->toStartWith('attachment');
});

it('ne sert une pièce qu\'aux membres du comité de l\'avis concerné', function () {
    Storage::disk('local')->put('candidats/cv.pdf', '%PDF-1.4 test');
    $posting = avis(PostingStatus::Preselection);
    $document = Document::factory()->create(['path' => 'candidats/cv.pdf']);
    $application = dossier($posting, S::EnExamen);
    $application->documents()->attach($document->id);
    $membre = membre($posting);
    app(ScreeningService::class)->declareConflicts($posting, $membre, [$application->id => ['has_conflict' => false]]);

    $this->actingAs($membre)->get("/interne/documents/{$document->id}")->assertOk();
    $this->actingAs(membre(avis(PostingStatus::Preselection)))->get("/interne/documents/{$document->id}")->assertForbidden();
    $this->actingAs(manager())->get("/interne/documents/{$document->id}")->assertForbidden();
    $this->actingAs(admin())->get("/interne/documents/{$document->id}")->assertForbidden();
});

it('ne sert aucune pièce à un visiteur ni à un candidat, même propriétaire', function () {
    Storage::disk('local')->put('candidats/cv.pdf', '%PDF-1.4 test');
    $candidate = candidat();
    $document = Document::factory()->create(['path' => 'candidats/cv.pdf', 'candidate_id' => $candidate->id]);

    $this->get("/interne/documents/{$document->id}")->assertRedirect('/interne/login');
    $this->actingAs($candidate, 'candidate')->get("/interne/documents/{$document->id}")->assertRedirect('/interne/login');
});
