<?php

use App\Models\Candidate;
use App\Notifications\CandidateResetPassword;
use App\Notifications\CandidateVerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

function inscription(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Fifamè', 'last_name' => 'Agossou', 'email' => 'fifame.agossou@exemple.bj',
        'phone' => '+229 01 97 11 22 33', 'password' => 'motdepasse-solide', 'password_confirmation' => 'motdepasse-solide',
        'consent' => true, 'site_web' => '',
    ], $overrides);
}

it('affiche les écrans d\'inscription et de connexion', function () {
    $this->get('/candidat/inscription')->assertOk();
    $this->get('/candidat/connexion')->assertOk();
    $this->get('/candidat/mot-de-passe-oublie')->assertOk();
});

it('inscrit un candidat, horodate son consentement et envoie l\'e-mail de vérification', function () {
    Notification::fake();

    $this->post('/candidat/inscription', inscription())->assertRedirect('/candidat/verification');

    $candidate = Candidate::query()->firstWhere('email', 'fifame.agossou@exemple.bj');
    expect($candidate)->not->toBeNull()
        ->and($candidate->consent_at)->not->toBeNull()
        ->and($candidate->consent_version)->toBe('2026-01')
        ->and($candidate->hasVerifiedEmail())->toBeFalse();
    $this->assertAuthenticatedAs($candidate, 'candidate');
    $this->assertGuest('web');
    Notification::assertSentTo($candidate, CandidateVerifyEmail::class);
});

it('refuse l\'inscription sans consentement explicite', function () {
    $this->post('/candidat/inscription', inscription(['consent' => false]))->assertSessionHasErrors('consent');
    expect(Candidate::query()->count())->toBe(0);
});

it('refuse une adresse e-mail déjà inscrite', function () {
    candidat(['email' => 'fifame.agossou@exemple.bj']);
    $this->post('/candidat/inscription', inscription())->assertSessionHasErrors('email');
});

it('bloque les robots qui remplissent le champ piège', function () {
    $this->post('/candidat/inscription', inscription(['site_web' => 'http://spam.example']))->assertStatus(422);
    expect(Candidate::query()->count())->toBe(0);
});

it('limite le nombre d\'inscriptions par minute', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/candidat/inscription', inscription(['consent' => false]));
    }
    $this->post('/candidat/inscription', inscription())->assertStatus(429);
});

it('renvoie le candidat non vérifié vers l\'écran de confirmation', function () {
    $this->actingAs(Candidate::factory()->unverified()->create(), 'candidate')
        ->get('/candidat')->assertRedirect('/candidat/verification');
});

it('confirme l\'adresse e-mail avec le lien signé', function () {
    $candidate = Candidate::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('candidat.verification.verifier', now()->addHour(), ['id' => $candidate->id, 'hash' => sha1($candidate->email)]);

    $this->get($url)->assertRedirect('/candidat/connexion');
    expect($candidate->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('refuse un lien de confirmation falsifié', function () {
    $candidate = Candidate::factory()->unverified()->create();
    $this->get("/candidat/verification/{$candidate->id}/".sha1($candidate->email))->assertForbidden();
    $url = URL::temporarySignedRoute('candidat.verification.verifier', now()->addHour(), ['id' => $candidate->id, 'hash' => sha1('autre@exemple.bj')]);
    $this->get($url)->assertForbidden();
    expect($candidate->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('connecte et déconnecte un candidat', function () {
    $candidate = candidat();

    $this->post('/candidat/connexion', ['email' => $candidate->email, 'password' => 'password'])->assertRedirect('/candidat');
    $this->assertAuthenticatedAs($candidate, 'candidate');
    $this->post('/candidat/deconnexion')->assertRedirect('/');
    $this->assertGuest('candidate');
});

it('refuse un mauvais mot de passe', function () {
    $candidate = candidat();
    $this->post('/candidat/connexion', ['email' => $candidate->email, 'password' => 'faux'])->assertSessionHasErrors('email');
    $this->assertGuest('candidate');
});

it('limite les tentatives de connexion', function () {
    $candidate = candidat();
    foreach (range(1, 5) as $i) {
        $this->post('/candidat/connexion', ['email' => $candidate->email, 'password' => 'faux']);
    }
    $this->post('/candidat/connexion', ['email' => $candidate->email, 'password' => 'password'])->assertStatus(429);
});

it('envoie un lien de réinitialisation sans révéler si le compte existe', function () {
    Notification::fake();
    $candidate = candidat();

    $this->post('/candidat/mot-de-passe-oublie', ['email' => $candidate->email])->assertSessionHas('status');
    $this->post('/candidat/mot-de-passe-oublie', ['email' => 'inconnu@exemple.bj'])->assertSessionHas('status');
    Notification::assertSentTo($candidate, CandidateResetPassword::class);
    Notification::assertCount(1);
});

it('réinitialise le mot de passe avec un jeton valide', function () {
    $candidate = candidat();
    $token = Password::broker('candidates')->createToken($candidate);

    $this->get("/candidat/reinitialiser/{$token}?email={$candidate->email}")->assertOk();
    $this->post('/candidat/reinitialiser', ['token' => $token, 'email' => $candidate->email, 'password' => 'nouveau-mot-de-passe', 'password_confirmation' => 'nouveau-mot-de-passe'])
        ->assertRedirect('/candidat/connexion');
    $this->post('/candidat/connexion', ['email' => $candidate->email, 'password' => 'nouveau-mot-de-passe'])->assertRedirect('/candidat');
});

it('refuse un jeton de réinitialisation invalide', function () {
    $candidate = candidat();
    $this->post('/candidat/reinitialiser', ['token' => 'faux', 'email' => $candidate->email, 'password' => 'nouveau-mot-de-passe', 'password_confirmation' => 'nouveau-mot-de-passe'])
        ->assertSessionHasErrors('email');
});
