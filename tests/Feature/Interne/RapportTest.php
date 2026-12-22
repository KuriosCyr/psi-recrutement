<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\PostingStatus;
use App\Exceptions\InvalidTransitionException;
use App\Mail\TemplateMail;
use App\Models\FinalReport;
use App\Services\ApplicationStateMachine;
use App\Services\DecisionService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
});

/** Concours avec toutes les décisions prises et un rapport généré. */
function concoursDecide(): array
{
    $c = concours();
    dossier($c['posting'], S::Ecarte, ['email' => 'ecarte@exemple.bj', 'gender' => 'F']);
    dossier($c['posting'], S::Desiste, ['email' => 'desiste@exemple.bj', 'gender' => 'M']);
    $rh = rh();
    app(DecisionService::class)->decide($c['posting'], [
        $c['apps']['Afi']->id => 'retenu', $c['apps']['Brice']->id => 'reserve', $c['apps']['Dieudonné']->id => 'non_retenu',
        $c['apps']['Carine']->id => 'non_retenu', $c['apps']['Eudes']->id => 'non_retenu',
    ], $rh);

    return $c + ['rh' => $rh];
}

it('génère le PV en PDF sur le disque privé, depuis les données', function () {
    ['posting' => $posting, 'rh' => $rh] = concoursDecide();

    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Le comité recommande le recrutement de Mme Afi Zinsou.'])->assertSessionHas('success');

    $report = FinalReport::query()->first();
    expect($report->version)->toBe(1)->and($report->generated_by)->toBe($rh->id)->and($report->validated_at)->toBeNull();
    Storage::disk('local')->assertExists($report->pdf_path);
    expect(Storage::disk('local')->get($report->pdf_path))->toStartWith('%PDF-');

    $response = $this->actingAs($rh)->get("/interne/rapports/{$report->id}/pdf")->assertOk();
    expect($response->headers->get('content-disposition'))->toContain("PV-{$posting->reference}-v1.pdf");
});

it('reprend dans le PV le poste, le comité, la chronologie, les statistiques, la méthode et le classement', function () {
    ['posting' => $posting, 'rh' => $rh, 'members' => [$president]] = concoursDecide();
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recommandation du comité.']);

    $s = FinalReport::query()->first()->snapshot;
    expect($s['posting']['reference'])->toBe($posting->reference)
        ->and($s['committee'][0])->toMatchArray(['name' => $president->name, 'role' => 'Président'])
        ->and($s['committee'])->toHaveCount(2)
        ->and(collect($s['chronology'])->pluck('label')->all())->toContain('Publication de l\'avis', 'Épreuve : Test écrit')
        ->and($s['stats']['received'])->toBe(7)
        ->and($s['stats']['screened_out'])->toBe(1)
        ->and($s['stats']['withdrawn'])->toBe(1)
        ->and($s['stats']['shortlisted'])->toBe(5)
        ->and($s['stats']['convoked'])->toBe(5)
        ->and($s['stats']['retained'])->toBe(1)
        ->and($s['stats']['gender']['Dossiers reçus'])->toMatchArray(['total' => 7, 'femmes' => 3])
        ->and($s['stats']['gender']['Convoqués'])->toMatchArray(['femmes' => 2, 'hommes' => 3, 'taux_femmes' => 40.0])
        ->and($s['stats']['gender']['Retenus'])->toMatchArray(['femmes' => 1, 'taux_femmes' => 100.0])
        ->and($s['method']['settings']['poids_epreuves'])->toEqual(70)
        ->and($s['method']['criteria'])->toHaveCount(3)
        ->and($s['method']['tests'])->toHaveCount(2)
        ->and($s['ranking'][0])->toMatchArray(['rank' => 1, 'name' => 'Zinsou Afi', 'final' => 81.67, 'status_label' => 'Retenu'])
        ->and($s['ranking'][1])->toMatchArray(['rank' => 2, 'status_label' => 'Liste de réserve', 'reserve_rank' => 1])
        ->and($s['ranking'][3]['classable'])->toBeFalse()
        ->and($s['recommendation'])->toBe('Recommandation du comité.');
});

it('versionne chaque génération et fige le classement de la version précédente', function () {
    ['posting' => $posting, 'rh' => $rh, 'apps' => $apps, 'tests' => [, $entretien]] = concoursDecide();
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Première version du rapport.']);

    // Une note est corrigée après la première génération.
    $entretien->participations()->where('application_id', $apps['Brice']->id)->update(['score' => 20]);
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Deuxième version du rapport.']);

    [$v2, $v1] = FinalReport::query()->orderByDesc('version')->get()->all();
    expect($v1->version)->toBe(1)->and($v2->version)->toBe(2)
        ->and($v1->snapshot['ranking'][0]['name'])->toBe('Zinsou Afi')
        ->and($v1->snapshot['ranking'][1]['final'])->toBe(78.67)
        ->and($v2->snapshot['ranking'][0]['name'])->toBe('Zinsou Brice')
        ->and($v1->pdf_path)->not->toBe($v2->pdf_path);
    Storage::disk('local')->assertExists($v1->pdf_path);
});

it('ne génère le rapport qu\'en délibération, avec une recommandation, par un RH', function () {
    ['posting' => $posting, 'rh' => $rh, 'members' => [$president]] = concoursDecide();

    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => ''])->assertSessionHasErrors('recommendation');
    $this->actingAs($president)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recommandation du comité.'])->assertForbidden();
    $posting->update(['status' => PostingStatus::Epreuves]);
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recommandation du comité.'])->assertSessionHas('error');
    expect(FinalReport::query()->count())->toBe(0);
});

it('réserve la validation du rapport au DRH', function () {
    ['posting' => $posting, 'rh' => $rh, 'members' => [$president]] = concoursDecide();
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recommandation du comité.']);
    $report = FinalReport::query()->first();

    foreach ([$rh, $president, manager(), admin()] as $user) {
        $this->actingAs($user)->post("/interne/rapports/{$report->id}/valider")->assertForbidden();
    }
    $this->actingAs($president)->get("/interne/rapports/{$report->id}/pdf")->assertForbidden();
    expect($posting->fresh()->status)->toBe(PostingStatus::Deliberation);
});

it('valide le rapport : l\'avis est clôturé et plus rien ne peut changer', function () {
    ['posting' => $posting, 'rh' => $rh, 'apps' => $apps] = concoursDecide();
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recommandation du comité.']);
    $report = FinalReport::query()->first();
    $drh = drh();

    $this->actingAs($drh)->post("/interne/rapports/{$report->id}/valider")->assertSessionHas('success');

    expect($posting->fresh()->status)->toBe(PostingStatus::Termine)
        ->and($report->fresh()->validated_by)->toBe($drh->id)
        ->and($report->fresh()->validated_at)->not->toBeNull();
    expect(fn () => app(ApplicationStateMachine::class)->transition($apps['Brice']->fresh(), S::Retenu, $drh))->toThrow(InvalidTransitionException::class);
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Nouvelle version interdite.'])->assertForbidden();
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/synthese/decisions", ['decisions' => [$apps['Brice']->id => 'retenu']])->assertForbidden();
    $this->actingAs($drh)->post("/interne/rapports/{$report->id}/valider")->assertForbidden();
    Mail::assertNothingQueued();
});

it('refuse de valider tant qu\'un dossier n\'a pas de décision', function () {
    ['posting' => $posting, 'apps' => $apps] = concours();
    $rh = rh();
    app(DecisionService::class)->decide($posting, [$apps['Afi']->id => 'retenu'], $rh);
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recommandation du comité.']);

    $this->actingAs(drh())->post('/interne/rapports/'.FinalReport::query()->first()->id.'/valider')->assertSessionHas('error', fn ($m) => str_contains($m, '4 dossier(s)'));
    expect($posting->fresh()->status)->toBe(PostingStatus::Deliberation);
});

it('refuse de valider un rapport dépassé : ancienne version ou décision modifiée depuis', function () {
    ['posting' => $posting, 'rh' => $rh, 'apps' => $apps] = concoursDecide();
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recommandation du comité.']);
    $v1 = FinalReport::query()->first();
    $drh = drh();

    $this->travel(5)->minutes();
    app(DecisionService::class)->decide($posting, [$apps['Brice']->id => 'retenu'], $rh);
    $this->actingAs($drh)->post("/interne/rapports/{$v1->id}/valider")->assertSessionHas('error', fn ($m) => str_contains($m, 'nouvelle version'));

    $this->travel(5)->minutes();
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recommandation mise à jour.']);
    $this->actingAs($drh)->post("/interne/rapports/{$v1->id}/valider")->assertForbidden();   // seule la dernière version se valide
    $this->actingAs($drh)->post('/interne/rapports/'.FinalReport::query()->where('version', 2)->first()->id.'/valider')->assertSessionHas('success');
    expect($posting->fresh()->status)->toBe(PostingStatus::Termine);
});

it('envoie à la validation les réponses adaptées : retenu, réserve, regret', function () {
    ['posting' => $posting, 'rh' => $rh, 'apps' => $apps] = concoursDecide();
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recommandation du comité.']);

    $this->actingAs(drh())->post('/interne/rapports/'.FinalReport::query()->first()->id.'/valider', ['notify' => true])
        ->assertSessionHas('success', fn ($m) => str_contains($m, '6 réponse(s)'));

    $envoye = fn (string $key, string $email) => Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === $key && $mail->hasTo($email));
    $envoye('decision_retenu', $apps['Afi']->email);
    $envoye('decision_reserve', $apps['Brice']->email);
    $envoye('decision_regret', $apps['Carine']->email);
    $envoye('decision_regret', 'ecarte@exemple.bj');
    Mail::assertQueued(TemplateMail::class, 6);
    Mail::assertNotQueued(TemplateMail::class, fn ($mail) => $mail->hasTo('desiste@exemple.bj'));
    expect($apps['Afi']->fresh()->decision_notified_at)->not->toBeNull()
        ->and($apps['Afi']->fresh()->publicStatus()->value)->toBe('clos');
});

it('n\'envoie chaque réponse qu\'une fois et jamais avant la validation du rapport', function () {
    ['posting' => $posting, 'rh' => $rh] = concoursDecide();

    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/synthese/notifications")->assertSessionHas('error');
    Mail::assertNothingQueued();

    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/rapports", ['recommendation' => 'Recommandation du comité.']);
    $this->actingAs(drh())->post('/interne/rapports/'.FinalReport::query()->first()->id.'/valider');
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/synthese/notifications")->assertSessionHas('success', fn ($m) => str_contains($m, '6 réponse(s)'));
    $this->actingAs($rh)->post("/interne/avis/{$posting->id}/synthese/notifications")->assertSessionHas('success', fn ($m) => str_contains($m, '0 réponse(s)'));

    Mail::assertQueued(TemplateMail::class, 6);
});
