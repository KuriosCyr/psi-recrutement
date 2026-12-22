<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\CommitteeRole;
use App\Enums\PostingStatus as P;
use App\Enums\Role;
use App\Mail\TemplateMail;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\ConflictDeclaration;
use App\Models\Test as Epreuve;
use App\Models\TestParticipation;
use App\Models\User;
use App\Services\Anonymizer;
use App\Services\PostingWorkflow;
use App\Services\ReportService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

// ---------------------------------------------------------------- Poids

it('complète à 100 % quand un seul poids est saisi', function (array $saisi, float $preselection, float $epreuves) {
    $posting = avis(P::Brouillon);
    $this->actingAs(rh())->put("/interne/avis/{$posting->id}", [
        'title' => $posting->title, 'type' => 'offre', 'contract_type' => 'cdd', 'location' => 'Cotonou', 'positions_count' => 1, 'description' => 'Texte', 'settings' => $saisi,
    ])->assertSessionHasNoErrors();

    expect($posting->fresh()->settings)->toEqual(['poids_preselection' => $preselection, 'poids_epreuves' => $epreuves]);
})->with([
    'présélection seule' => [['poids_preselection' => 60, 'poids_epreuves' => null], 60.0, 40.0],
    'épreuves seules' => [['poids_epreuves' => 55], 45.0, 55.0],
    'zéro est une valeur' => [['poids_preselection' => 0], 0.0, 100.0],
]);

it('lit un ancien avis enregistré avec un seul poids sans dépasser 100 %', function () {
    $rules = avis(P::Brouillon, ['settings' => ['poids_preselection' => 60]])->scoringSettings();
    expect($rules['poids_preselection'])->toBe(60.0)->and($rules['poids_epreuves'])->toBe(40.0);
});

// ---------------------------------------------------------------- Conservation

it('compte la durée de conservation depuis la fin de l\'avis, pas depuis la dernière écriture sur le dossier', function () {
    $fini = dossier(avis(P::Termine, ['ended_at' => now()->subMonths(25)]), S::NonRetenu);
    $recent = dossier(avis(P::Termine, ['ended_at' => now()->subMonth()]), S::Ecarte);
    Application::query()->whereKey($fini->id)->update(['updated_at' => now()]);
    Application::query()->whereKey($recent->id)->update(['updated_at' => now()->subMonths(30)]);

    expect(app(Anonymizer::class)->anonymizeExpired())->toBe(1)
        ->and($fini->fresh()->anonymized_at)->not->toBeNull()
        ->and($recent->fresh()->anonymized_at)->toBeNull();
});

it('anonymise aussi un « retenu » quand l\'avis a été annulé', function () {
    $annule = dossier(avis(P::Annule, ['ended_at' => now()->subMonths(25)]), S::Retenu);
    $recrute = dossier(avis(P::Termine, ['ended_at' => now()->subMonths(25)]), S::Retenu);
    app(Anonymizer::class)->anonymizeExpired();

    expect($annule->fresh()->anonymized_at)->not->toBeNull()->and($recrute->fresh()->anonymized_at)->toBeNull();
});

it('date la fin de l\'avis à son annulation et à sa validation finale', function () {
    $workflow = app(PostingWorkflow::class);
    $annule = $workflow->transition(avis(), P::Annule, rh());
    $termine = $workflow->transition(avis(P::Deliberation), P::Termine, drh(), viaReport: true);
    $enCours = $workflow->transition(avis(), P::Cloture, rh());

    expect($annule->fresh()->ended_at)->not->toBeNull()->and($termine->fresh()->ended_at)->not->toBeNull()->and($enCours->fresh()->ended_at)->toBeNull();
});

// ---------------------------------------------------------------- Avis annulé

it('permet de prévenir tous les candidats d\'un avis annulé, une seule fois', function () {
    Mail::fake();
    $posting = avis(P::Epreuves);
    foreach ([S::Convoque, S::Ecarte, S::EnExamen, S::Desiste] as $status) {
        dossier($posting, $status, ['email' => $status->value.'@exemple.bj']);
    }
    dossier($posting, S::Ecarte, ['email' => 'retire@exemple.bj', 'withdrawn_at' => now()]);
    $url = "/interne/avis/{$posting->id}/synthese";

    $this->actingAs(rh())->post("{$url}/notifications")->assertSessionHas('error');
    $this->post("/interne/avis/{$posting->id}/etape", ['status' => 'annule'])->assertSessionHas('success', fn ($m) => str_contains($m, '3 candidat(s) restent à prévenir'));
    Mail::assertNothingQueued();

    $this->get($url)->assertInertia(fn ($p) => $p->where('can.notify', true)->where('pendingNotifications', 3));
    $this->post("{$url}/notifications")->assertSessionHas('success', fn ($m) => str_contains($m, '3 réponse(s)'));
    $this->post("{$url}/notifications")->assertSessionHas('success', fn ($m) => str_contains($m, '0 réponse(s)'));

    foreach (['convoque', 'ecarte', 'en_examen'] as $name) {
        Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'avis_annule' && $mail->hasTo("{$name}@exemple.bj"));
    }
    Mail::assertQueued(TemplateMail::class, 3);
});

it('ne compte à prévenir que les dossiers décidés tant que l\'avis n\'est pas annulé', function () {
    $posting = avis(P::Deliberation);
    dossier($posting, S::Convoque);
    dossier($posting, S::NonRetenu);
    expect(app(ReportService::class)->awaitingReply($posting)->count())->toBe(1);
});

it('n\'envoie plus de rappel d\'épreuve quand l\'avis est annulé', function (P $status, int $rappels) {
    Mail::fake();
    $posting = avis($status);
    $test = Epreuve::factory()->create(['job_posting_id' => $posting->id, 'scheduled_at' => now()->addDay()->setTime(9, 0)]);
    TestParticipation::query()->create(['test_id' => $test->id, 'application_id' => dossier($posting, S::Convoque)->id, 'convoked_at' => now()]);

    $this->artisan('recrutement:rappels-convocations')->assertSuccessful();
    Mail::assertQueued(TemplateMail::class, $rappels);
})->with([[P::Epreuves, 1], [P::Annule, 0]]);

// ---------------------------------------------------------------- Journal d'audit

it('cache à l\'administrateur le contenu des actions de recrutement, y compris par la recherche', function () {
    $application = dossier(avis(P::Preselection), S::EnExamen);
    $this->actingAs(rh())->post("/interne/dossiers/{$application->id}/statut", ['status' => 'ecarte', 'reason' => 'Motif confidentiel']);
    AuditLog::record('utilisateur.creation', agent(), 'Compte créé pour Rosine');

    $page = $this->actingAs(admin())->get('/interne/admin/audit')->assertDontSee($application->reference)->assertDontSee('Motif confidentiel');
    $page->assertInertia(fn ($p) => $p->has('logs.data', 2)
        ->where('logs.data.0.masked', false)->where('logs.data.0.description', 'Compte créé pour Rosine')
        ->where('logs.data.1.masked', true)->where('logs.data.1.description', null)->where('logs.data.1.properties', null)->where('logs.data.1.action', 'dossier.statut'));
    $this->get('/interne/admin/audit?q='.$application->reference)->assertInertia(fn ($p) => $p->has('logs.data', 0));
    $this->get('/interne/admin/audit?q=Rosine')->assertInertia(fn ($p) => $p->has('logs.data', 1));

    $this->actingAs(drh())->get('/interne/admin/audit?q='.$application->reference)
        ->assertInertia(fn ($p) => $p->has('logs.data', 1)->where('logs.data.0.masked', false)->where('logs.data.0.properties.motif', 'Motif confidentiel'));
});

it('masque à l\'administrateur une action inconnue plutôt que de la montrer', function () {
    AuditLog::record('nouveau.module', null, 'Secret');
    $this->actingAs(admin())->get('/interne/admin/audit')->assertInertia(fn ($p) => $p->where('logs.data.0.masked', true));
});

it('masque au DRH évaluateur le détail de l\'avis qu\'il évalue, jusqu\'à sa fin', function () {
    $drh = drh();
    $evalue = avis(P::Preselection);
    $observe = avis(P::Preselection);
    membre($evalue, CommitteeRole::Membre, $drh);
    membre($observe, CommitteeRole::Observateur, $drh);
    AuditLog::record('avis.etape', $observe, 'visible');
    AuditLog::record('avis.etape', $evalue, 'secret avis');
    AuditLog::record('dossier.statut', dossier($evalue), 'secret dossier');

    $this->actingAs($drh)->get('/interne/admin/audit')->assertDontSee('secret')->assertInertia(fn ($p) => $p->has('logs.data', 3)->where('logs.data.2.description', 'visible'));
    $this->get('/interne/admin/audit?q=secret')->assertInertia(fn ($p) => $p->has('logs.data', 0));

    $evalue->update(['status' => P::Termine]);
    $this->get('/interne/admin/audit?q=secret')->assertInertia(fn ($p) => $p->has('logs.data', 2));
});

it('masque au DRH le détail d\'un avis pour lequel il a un conflit d\'intérêts en cours', function (bool $conflit, int $visibles) {
    $drh = drh();
    $application = dossier(avis(P::Preselection));
    ConflictDeclaration::query()->create(['user_id' => $drh->id, 'job_posting_id' => $application->job_posting_id, 'application_id' => $application->id, 'has_conflict' => $conflit, 'declared_at' => now()]);
    AuditLog::record('dossier.statut', $application, 'secret dossier');

    $this->actingAs($drh)->get('/interne/admin/audit?q=secret')->assertInertia(fn ($p) => $p->has('logs.data', $visibles));
})->with(['conflit' => [true, 0], 'aucun conflit' => [false, 1]]);

// ---------------------------------------------------------------- Comptes de démonstration

it('ne crée jamais les comptes de démonstration en production', function () {
    app()->detectEnvironment(fn () => 'production');
    putenv('ADMIN_EMAIL=premier.admin@psi.org');
    $_ENV['ADMIN_EMAIL'] = $_SERVER['ADMIN_EMAIL'] = 'premier.admin@psi.org';

    try {
        expect(fn () => (new DemoSeeder)->run())->toThrow(RuntimeException::class, 'interdit en production');
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();
    } finally {
        putenv('ADMIN_EMAIL');
        unset($_ENV['ADMIN_EMAIL'], $_SERVER['ADMIN_EMAIL']);
        app()->detectEnvironment(fn () => 'testing');
    }

    $user = User::query()->sole();
    expect($user->email)->toBe('premier.admin@psi.org')->and($user->role)->toBe(Role::Admin)->and(Hash::check('password', $user->password))->toBeFalse();
});

it('donne un mot de passe tiré au hasard aux comptes de démonstration hors poste de développement', function () {
    app()->detectEnvironment(fn () => 'staging');
    try {
        $this->seed(DemoSeeder::class);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
    expect(Hash::check('password', User::query()->firstWhere('email', 'drh@psi-benin.test')->password))->toBeFalse();
});
