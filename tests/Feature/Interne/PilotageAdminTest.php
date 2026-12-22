<?php

use App\Enums\ApplicationStatus as S;
use App\Enums\PostingStatus;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Mail\TemplateMail;
use App\Models\AuditLog;
use App\Models\EmailTemplate;
use App\Models\FinalReport;
use App\Models\RecruitmentRequest;
use App\Models\Setting;
use App\Models\Test;
use App\Models\TestParticipation;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use PhpOffice\PhpSpreadsheet\IOFactory;

it('adapte le tableau de bord au rôle de chacun', function () {
    RecruitmentRequest::factory()->status(RequestStatus::Soumise)->create();
    [$posting] = avisAvecGrille();
    $member = membre($posting);
    dossier($posting, S::EnExamen);
    $manager = manager();
    RecruitmentRequest::factory()->create(['user_id' => $manager->id]);

    $this->actingAs(rh())->get('/interne/tableau-de-bord')->assertOk()->assertInertia(fn ($p) => $p->component('Dashboard')->has('pilotage.by_stage')->where('toValidate', null)->where('myRequests', null));
    $this->actingAs(drh())->get('/interne/tableau-de-bord')->assertInertia(fn ($p) => $p->has('toValidate', 1)->has('pilotage'));
    $this->actingAs($manager)->get('/interne/tableau-de-bord')->assertInertia(fn ($p) => $p->where('pilotage', null)->has('myRequests', 1));
    $this->actingAs($member)->get('/interne/tableau-de-bord')->assertInertia(fn ($p) => $p->where('pilotage', null)->where('myRequests', null)->where('myCommittees.0.pending', 1));
    $this->actingAs(admin())->get('/interne/tableau-de-bord')->assertInertia(fn ($p) => $p->where('pilotage', null)->has('myCommittees', 0));
});

it('calcule les indicateurs de pilotage : étapes, sources, taux de femmes, retards', function () {
    $publie = avis();
    dossier($publie, S::Recue, ['gender' => 'F', 'source' => 'en_ligne']);
    dossier($publie, S::Recue, ['gender' => 'M', 'source' => 'papier']);
    [$preselection] = avisAvecGrille();
    $member = membre($preselection);
    dossier($preselection, S::EnExamen, ['gender' => 'F']);
    $epreuves = avis(PostingStatus::Epreuves);
    $convoquee = dossier($epreuves, S::Convoque, ['gender' => 'F']);
    dossier($epreuves, S::Preselectionne, ['gender' => 'M']);
    TestParticipation::query()->create(['test_id' => Test::factory()->create(['job_posting_id' => $epreuves->id])->id, 'application_id' => $convoquee->id, 'convoked_at' => now()]);
    avis(PostingStatus::Brouillon);

    $stats = app(DashboardService::class)->stats();

    expect(collect($stats['by_stage'])->pluck('n', 'value')->all())->toMatchArray(['publie' => 1, 'preselection' => 1, 'epreuves' => 1, 'cloture' => 0])
        ->and(collect($stats['postings'])->firstWhere('id', $publie->id))->toMatchArray(['total' => 2, 'sources' => ['en_ligne' => 1, 'email' => 0, 'papier' => 1]])
        ->and($stats['gender'][0])->toMatchArray(['label' => 'Dossiers reçus', 'total' => 5, 'femmes' => 3, 'taux' => 60.0])
        ->and($stats['gender'][1])->toMatchArray(['label' => 'Présélectionnés', 'total' => 2, 'femmes' => 1, 'taux' => 50.0])
        ->and($stats['gender'][2])->toMatchArray(['label' => 'Convoqués', 'total' => 1, 'taux' => 100.0])
        ->and($stats['gender'][3]['taux'])->toBeNull()
        ->and($stats['late'])->toHaveCount(1)
        ->and($stats['late'][0])->toMatchArray(['member' => $member->name, 'pending' => 1])
        ->and($stats['average_days'])->toBeNull();
});

it('calcule le délai moyen de recrutement entre la publication et la validation du rapport', function () {
    foreach ([30, 50] as $days) {
        $posting = avis(PostingStatus::Termine, ['published_at' => now()->subDays($days)]);
        FinalReport::query()->create(['job_posting_id' => $posting->id, 'version' => 1, 'recommendation' => 'x', 'snapshot' => [], 'pdf_path' => 'x.pdf', 'validated_at' => now()]);
    }

    expect(app(DashboardService::class)->averageDaysToHire())->toBe(40.0);
});

it('réserve le pilotage et son export Excel aux RH et DRH', function () {
    dossier(avis(), S::Recue);
    foreach ([manager(), agent(), admin()] as $user) {
        $this->actingAs($user)->get('/interne/pilotage')->assertForbidden();
        $this->actingAs($user)->get('/interne/pilotage/export')->assertForbidden();
    }
    $this->actingAs(drh())->get('/interne/pilotage')->assertOk()->assertInertia(fn ($p) => $p->component('interne/Pilotage')->has('stats.postings', 1));

    $response = $this->actingAs(rh())->get('/interne/pilotage/export')->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, $response->streamedContent());
    $book = IOFactory::load($path);
    unlink($path);
    expect($book->getSheetNames())->toBe(['Avis en cours', 'Avis par étape', 'Femmes par étape', 'Évaluations en retard'])
        ->and($book->getSheetByName('Avis en cours')->getCell('F2')->getValue())->toBe(1);
});

it('réserve l\'administration au rôle Admin', function () {
    foreach ([rh(), drh(), manager(), agent()] as $user) {
        foreach (['utilisateurs', 'gabarits', 'parametres', 'audit'] as $page) {
            $this->actingAs($user)->get("/interne/admin/{$page}")->assertForbidden();
        }
        $this->actingAs($user)->post('/interne/admin/utilisateurs', ['name' => 'X', 'email' => 'x@psi.org', 'role' => 'admin'])->assertForbidden();
        $this->actingAs($user)->put('/interne/admin/parametres', [])->assertForbidden();
    }
    foreach (['utilisateurs', 'gabarits', 'parametres', 'audit'] as $page) {
        $this->actingAs(admin())->get("/interne/admin/{$page}")->assertOk();
    }
});

it('crée un compte du personnel avec un rôle et lui envoie un lien pour choisir son mot de passe', function () {
    Notification::fake();

    $this->actingAs(admin())->post('/interne/admin/utilisateurs', ['name' => 'Rosine Quenum', 'email' => 'rosine.quenum@psi.org', 'role' => 'rh', 'job_title' => 'Chargée RH'])
        ->assertSessionHas('success');

    $user = User::query()->firstWhere('email', 'rosine.quenum@psi.org');
    expect($user->role)->toBe(Role::Rh)->and($user->is_active)->toBeTrue()->and($user->job_title)->toBe('Chargée RH');
    Notification::assertSentTo($user, ResetPassword::class);
    expect(AuditLog::query()->where('action', 'utilisateur.creation')->count())->toBe(1);
});

it('modifie le rôle d\'un compte, le désactive, et refuse les doublons d\'e-mail', function () {
    $admin = admin();
    $user = agent();
    $data = fn (array $o = []) => array_merge(['name' => $user->name, 'email' => $user->email, 'role' => 'manager', 'is_active' => true], $o);

    $this->actingAs($admin)->put("/interne/admin/utilisateurs/{$user->id}", $data())->assertSessionHas('success');
    expect($user->fresh()->role)->toBe(Role::Manager);
    $this->put("/interne/admin/utilisateurs/{$user->id}", $data(['is_active' => false]))->assertSessionHas('success');
    expect($user->fresh()->is_active)->toBeFalse();
    $this->put("/interne/admin/utilisateurs/{$user->id}", $data(['email' => $admin->email]))->assertSessionHasErrors('email');
    $this->put("/interne/admin/utilisateurs/{$user->id}", $data(['role' => 'superadmin']))->assertSessionHasErrors('role');
    expect(AuditLog::query()->where('action', 'utilisateur.modification')->latest('id')->first()->properties['actif'])->toBeFalse();
});

it('empêche un administrateur de se retirer ses droits ou de se désactiver', function () {
    $admin = admin();
    $data = ['name' => $admin->name, 'email' => $admin->email];

    $this->actingAs($admin)->put("/interne/admin/utilisateurs/{$admin->id}", $data + ['role' => 'rh', 'is_active' => true])->assertSessionHas('error');
    $this->put("/interne/admin/utilisateurs/{$admin->id}", $data + ['role' => 'admin', 'is_active' => false])->assertSessionHas('error');
    expect($admin->fresh()->role)->toBe(Role::Admin)->and($admin->fresh()->is_active)->toBeTrue();
});

it('permet de modifier un modèle d\'e-mail, refuse une variable inconnue et sait rétablir le texte d\'origine', function () {
    $this->actingAs(admin())->get('/interne/admin/gabarits')->assertInertia(fn ($p) => $p->has('templates', 12));
    $template = EmailTemplate::query()->firstWhere('key', 'decision_regret');

    $this->put("/interne/admin/gabarits/{$template->id}", ['subject' => 'Réponse — {{ poste }}', 'body' => 'Bonjour {{ prenom }}, merci.'])->assertSessionHas('success');
    $this->put("/interne/admin/gabarits/{$template->id}", ['subject' => 'Objet', 'body' => 'Bonjour {{ salaire }}'])->assertSessionHasErrors('body');
    expect($template->fresh()->body)->toBe('Bonjour {{ prenom }}, merci.');

    $mail = new TemplateMail('decision_regret', ['prenom' => 'Afi', 'poste' => 'Comptable']);
    expect($mail->envelope()->subject)->toBe('Réponse — Comptable')->and($mail->render())->toContain('Bonjour Afi, merci.');

    $this->put("/interne/admin/gabarits/{$template->id}", ['reset' => true])->assertSessionHas('success');
    expect($template->fresh()->subject)->toBe('Suite à votre candidature — {{ poste }}');
});

it('met les e-mails en file d\'attente et neutralise le HTML venu des candidats', function () {
    $mail = new TemplateMail('candidature_recue', ['prenom' => '<script>alert(1)</script>', 'poste' => 'Comptable', 'reference' => 'R', 'dossier' => 'D', 'lien' => 'https://exemple.bj']);

    expect($mail)->toBeInstanceOf(ShouldQueue::class)
        ->and($mail->render())->not->toContain('<script>alert(1)</script>')->toContain('Comptable')
        ->and(config('queue.default'))->not->toBeNull();
});

it('enregistre les paramètres généraux, qui deviennent les valeurs par défaut des avis', function () {
    $valeurs = ['poids_preselection' => 40, 'poids_epreuves' => 60, 'seuil_preselection' => 55, 'seuil_ecart' => 25, 'duree_conservation_mois' => 36, 'taille_max_fichier_mo' => 8, 'delai_relance_jours' => 2, 'version_consentement' => '2026-02'];
    $this->actingAs(admin());

    $this->put('/interne/admin/parametres', ['poids_epreuves' => 70] + $valeurs)->assertSessionHasErrors('poids_epreuves');
    $this->put('/interne/admin/parametres', ['duree_conservation_mois' => 0] + $valeurs)->assertSessionHasErrors('duree_conservation_mois');
    $this->put('/interne/admin/parametres', $valeurs)->assertSessionHas('success');

    expect((int) Setting::get('duree_conservation_mois'))->toBe(36)
        ->and(avis()->setting('poids_preselection'))->toBe(40.0)
        ->and(avis(PostingStatus::Publie, ['settings' => ['poids_preselection' => 20]])->setting('poids_preselection'))->toBe(20.0)
        ->and(AuditLog::query()->where('action', 'parametres.modification')->first()->properties['duree_conservation_mois'])->toMatchArray(['avant' => 24, 'apres' => 36]);
});

it('permet de consulter et de filtrer le journal d\'audit', function () {
    $rh = rh();
    $posting = avis(PostingStatus::Preselection);
    $this->actingAs($rh)->post('/interne/dossiers/'.dossier($posting, S::EnExamen)->id.'/statut', ['status' => 'ecarte', 'reason' => 'Hors profil']);
    $this->actingAs($rh)->put("/interne/avis/{$posting->id}/grille", ['criteria' => [['label' => 'Diplôme', 'type' => 'eliminatoire']]]);
    $admin = admin();
    $this->actingAs($admin);

    $this->get('/interne/admin/audit')->assertInertia(fn ($p) => $p->component('interne/admin/Audit')->has('logs.data', 2)->where('logs.data.0.actor', $rh->name));
    $this->get('/interne/admin/audit?action=dossier')->assertInertia(fn ($p) => $p->has('logs.data', 1)->where('logs.data.0.action', 'dossier.statut')->where('logs.data.0.properties.motif', 'Hors profil'));
    $this->get('/interne/admin/audit?q=Grille')->assertInertia(fn ($p) => $p->has('logs.data', 1));
    $this->get("/interne/admin/audit?user_id={$admin->id}")->assertInertia(fn ($p) => $p->has('logs.data', 0));
    $this->get('/interne/admin/audit?du='.now()->addDay()->format('Y-m-d'))->assertInertia(fn ($p) => $p->has('logs.data', 0));
    $this->get('/interne/admin/audit?au='.now()->format('Y-m-d'))->assertInertia(fn ($p) => $p->has('logs.data', 2));
});

it('protège chaque route interne par la connexion du personnel et chaque route candidat par son propre guard', function () {
    $candidatPubliques = ['candidat.inscription', 'candidat.connexion', 'candidat.mdp.oublie', 'candidat.mdp.reinitialiser', 'candidat.mdp.enregistrer', 'candidat.verification.verifier'];
    $internes = 0;

    foreach (Route::getRoutes() as $route) {
        $middleware = $route->gatherMiddleware();
        // Seuls les écrans de connexion (réservés aux visiteurs) et la redirection d'accueil échappent à la règle.
        if (str_starts_with($route->uri(), 'interne') && $route->uri() !== 'interne' && ! in_array('guest:web', $middleware, true)) {
            $internes++;
            expect(collect($middleware)->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'auth:web') || $m === 'auth' || str_starts_with($m, 'auth:'.config('fortify.guard')))))
                ->toBeTrue("Route interne sans authentification : {$route->uri()}");
            expect($middleware)->not->toContain('auth:candidate');
        }
        if (str_starts_with($route->uri(), 'candidat') && ! in_array($route->getName(), $candidatPubliques, true) && ! in_array('guest:candidate', $middleware, true)) {
            expect(in_array('auth:candidate', $middleware, true))->toBeTrue("Route candidat sans authentification : {$route->uri()}");
        }
    }
    expect($internes)->toBeGreaterThan(70);
});

it('refuse toutes les fonctions de gestion à un membre du personnel sans rôle particulier', function () {
    $this->actingAs(agent());

    foreach (['demandes', 'demandes/create', 'avis', 'avis/create', 'qcm-questions', 'pilotage', 'pilotage/export', 'admin/utilisateurs', 'admin/gabarits', 'admin/parametres', 'admin/audit'] as $page) {
        $this->get("/interne/{$page}")->assertForbidden();
    }
    $this->get('/interne/tableau-de-bord')->assertOk();
    $this->get('/interne/evaluations')->assertOk()->assertInertia(fn ($p) => $p->has('postings', 0));
});
