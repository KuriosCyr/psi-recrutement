<?php

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

it('renvoie un visiteur vers la bonne page de connexion selon l\'espace', function () {
    $this->get('/interne/tableau-de-bord')->assertRedirect('/interne/login');
    $this->get('/candidat')->assertRedirect('/candidat/connexion');
});

it('interdit l\'espace interne à un candidat connecté', function () {
    $this->actingAs(candidat(), 'candidate');

    foreach (['/interne/tableau-de-bord', '/interne/reglages/profil', '/interne/avis', '/interne/demandes', '/interne/admin/utilisateurs'] as $url) {
        expect($this->get($url)->status())->toBeIn([302, 404], $url);
    }
    $this->get('/interne/tableau-de-bord')->assertRedirect('/interne/login');
    $this->assertGuest('web');
});

it('interdit l\'espace candidat à un membre du personnel', function () {
    $this->actingAs(rh(), 'web')->get('/candidat')->assertRedirect('/candidat/connexion');
    $this->assertGuest('candidate');
});

it('ne connecte pas un candidat avec le formulaire du personnel, ni l\'inverse', function () {
    $candidate = candidat();
    $this->post('/interne/login', ['email' => $candidate->email, 'password' => 'password']);
    $this->assertGuest('web');

    $user = rh();
    $this->post('/candidat/connexion', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest('candidate');
});

it('connecte un membre du personnel actif et note la date', function () {
    $user = rh();
    $this->post('/interne/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/interne/tableau-de-bord');
    $this->assertAuthenticatedAs($user, 'web');
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('refuse la connexion d\'un compte désactivé', function () {
    $user = User::factory()->rh()->inactive()->create();
    $this->post('/interne/login', ['email' => $user->email, 'password' => 'password']);
    $this->assertGuest('web');
});

it('déconnecte un compte désactivé en cours de session', function () {
    $user = rh();
    $this->actingAs($user)->get('/interne/tableau-de-bord')->assertOk();
    $user->update(['is_active' => false]);
    $this->get('/interne/tableau-de-bord')->assertRedirect('/interne/login');
    $this->assertGuest('web');
});

it('n\'offre aucune inscription libre au personnel', function () {
    $this->get('/interne/register')->assertNotFound();
    $this->post('/interne/register', ['name' => 'X', 'email' => 'x@exemple.bj', 'password' => 'password', 'password_confirmation' => 'password'])->assertNotFound();
});

function microsoft(string $email, string $id = 'ms-123'): void
{
    config(['services.microsoft.client_id' => 'app-psi', 'services.microsoft.tenant' => '11111111-2222-3333-4444-555555555555']);
    $user = (new SocialiteUser)->map(['id' => $id, 'email' => $email, 'name' => 'Test']);
    Socialite::shouldReceive('driver->user')->andReturn($user);
}

it('connecte par Microsoft un compte existant et actif', function () {
    $user = rh();
    microsoft(strtoupper($user->email));

    $this->get('/interne/auth/microsoft/retour')->assertRedirect('/interne/tableau-de-bord');
    $this->assertAuthenticatedAs($user, 'web');
    expect($user->fresh()->microsoft_id)->toBe('ms-123');
});

it('ferme la connexion Microsoft tant que l\'annuaire de PSI n\'est pas désigné', function (?string $tenant) {
    $user = rh();
    microsoft($user->email);
    config(['services.microsoft.tenant' => $tenant]);

    $this->get('/interne/login')->assertInertia(fn ($p) => $p->where('microsoft', false));
    $this->get('/interne/auth/microsoft')->assertRedirect('/interne/login');
    $this->get('/interne/auth/microsoft/retour')->assertRedirect('/interne/login');
    $this->assertGuest('web');
})->with([null, '', 'common', 'Organizations', 'consumers']);

it('refuse par Microsoft une adresse inconnue : aucun compte n\'est créé', function () {
    microsoft('inconnu@psi.org');

    $this->get('/interne/auth/microsoft/retour')->assertRedirect('/interne/login');
    $this->assertGuest('web');
    expect(User::query()->count())->toBe(0);
});

it('refuse par Microsoft un compte désactivé', function () {
    $user = User::factory()->inactive()->create();
    microsoft($user->email);

    $this->get('/interne/auth/microsoft/retour')->assertRedirect('/interne/login');
    $this->assertGuest('web');
});

it('revient à la connexion si Microsoft renvoie une erreur', function () {
    config(['services.microsoft.client_id' => 'app-psi', 'services.microsoft.tenant' => 'psi.org']);
    Socialite::shouldReceive('driver->user')->andThrow(new RuntimeException('refus'));
    $this->get('/interne/auth/microsoft/retour')->assertRedirect('/interne/login');
});
