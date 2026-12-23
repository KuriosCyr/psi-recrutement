<?php

use App\Enums\PostingStatus;
use App\Mail\TemplateMail;
use App\Models\Department;
use App\Models\JobAlert;
use App\Models\JobPosting;
use Illuminate\Support\Facades\Mail;

it('n\'affiche que les avis publiés, ouverts et non échus', function () {
    $ouvert = avis();
    avis(PostingStatus::Brouillon);
    avis(PostingStatus::Cloture);
    JobPosting::factory()->expired()->create();
    avis(PostingStatus::Publie, ['opens_at' => now()->addDays(3)]);

    $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('public/Avis')
        ->has('postings.data', 1)->where('postings.data.0.slug', $ouvert->slug));
});

it('donne la date limite en deux morceaux pour la liste des avis', function () {
    $this->travelTo('2026-12-20 09:00');
    avis(PostingStatus::Publie, ['opens_at' => now()->subDay(), 'closes_at' => '2027-01-04 17:00:00']);

    $this->get('/')->assertInertia(fn ($page) => $page
        ->where('postings.data.0.closes_day', '04')
        ->where('postings.data.0.closes_month', 'janv. 2027'));
});

it('filtre les avis par type, contrat, lieu, département et mot-clé', function () {
    $sante = Department::factory()->create();
    $cible = avis(PostingStatus::Publie, ['title' => 'Consultant en nutrition', 'type' => 'consultance', 'contract_type' => 'consultance', 'location' => 'Parakou', 'department_id' => $sante->id]);
    avis(PostingStatus::Publie, ['title' => 'Chauffeur', 'location' => 'Cotonou']);

    foreach (['?type=consultance', '?contrat=consultance', '?lieu=Parakou', "?departement={$sante->id}", '?q=nutrition', '?q='.$cible->reference] as $query) {
        $this->get('/'.$query)->assertInertia(fn ($page) => $page->has('postings.data', 1)->where('postings.data.0.slug', $cible->slug));
    }
    $this->get('/?type=stage')->assertInertia(fn ($page) => $page->has('postings.data', 0));
});

it('rend côté serveur le titre, la description, Open Graph et les données structurées JobPosting', function () {
    $posting = avis(PostingStatus::Publie, ['title' => 'Infirmier superviseur', 'summary' => 'Supervision des points de prestation.']);

    $html = $this->get("/avis/{$posting->slug}")->assertOk()->getContent();

    expect($html)->toContain('<title inertia>Infirmier superviseur')
        ->toContain('<meta name="description" content="Supervision des points de prestation.">')
        ->toContain('property="og:title"')
        ->toContain('<link rel="canonical" href="'.route('carrieres.show', $posting->slug).'">')
        ->toContain('application/ld+json')
        ->toContain('"@type":"JobPosting"')
        ->toContain('"addressCountry":"BJ"')
        ->toContain('<noscript><h1>Infirmier superviseur</h1>')
        ->not->toContain('noindex');
});

it('garde un avis clos consultable mais fermé aux candidatures et sans données structurées', function () {
    $posting = avis(PostingStatus::Cloture);

    $response = $this->get("/avis/{$posting->slug}")->assertOk()->assertInertia(fn ($page) => $page->where('posting.is_open', false));
    expect($response->getContent())->not->toContain('application/ld+json');
});

it('ne montre jamais un brouillon, un avis annulé ou un avis pas encore ouvert', function () {
    foreach ([avis(PostingStatus::Brouillon), avis(PostingStatus::Annule), avis(PostingStatus::Publie, ['opens_at' => now()->addDay()])] as $posting) {
        $this->get("/avis/{$posting->slug}")->assertNotFound();
        $this->get("/avis/{$posting->slug}/pdf")->assertNotFound();
    }
});

it('neutralise le HTML saisi dans la description d\'un avis', function () {
    $posting = avis(PostingStatus::Publie, ['description' => "Texte **important**\n\n<script>alert(1)</script><img src=x onerror=alert(1)>"]);

    $this->get("/avis/{$posting->slug}")->assertInertia(fn ($page) => $page
        ->where('posting.description_html', fn ($html) => str_contains($html, '<strong>important</strong>') && ! str_contains($html, '<script') && ! str_contains($html, '<img')));
});

it('fournit une version PDF imprimable de l\'avis', function () {
    $posting = avis();

    $response = $this->get("/avis/{$posting->slug}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF-');
});

it('publie un plan du site avec les avis ouverts uniquement', function () {
    $ouvert = avis();
    $brouillon = avis(PostingStatus::Brouillon);

    $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('content-type', 'application/xml')->getContent();
    expect($xml)->toContain("/avis/{$ouvert->slug}")->not->toContain($brouillon->slug);
});

it('demande une confirmation par e-mail avant d\'activer une alerte', function () {
    Mail::fake();

    $this->post('/alertes', ['email' => 'Visiteur@Exemple.bj', 'posting_type' => 'stage'])->assertSessionHas('success');

    $alert = JobAlert::query()->first();
    expect($alert->email)->toBe('visiteur@exemple.bj')->and($alert->confirmed_at)->toBeNull();
    Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'alerte_confirmation' && str_contains($mail->data['lien'], $alert->token));

    $this->get("/alertes/confirmer/{$alert->token}")->assertOk();
    expect($alert->fresh()->confirmed_at)->not->toBeNull();
    $this->get("/alertes/desabonner/{$alert->token}")->assertOk();
    expect(JobAlert::query()->count())->toBe(0);
});

it('active tout de suite l\'alerte d\'un candidat connecté et vérifié', function () {
    Mail::fake();
    $candidate = candidat();

    $this->actingAs($candidate, 'candidate')->post('/alertes', ['email' => $candidate->email]);

    expect(JobAlert::query()->first()->confirmed_at)->not->toBeNull();
    Mail::assertNothingQueued();
});

it('refuse une alerte envoyée par un robot ou avec une adresse invalide', function () {
    $this->post('/alertes', ['email' => 'a@exemple.bj', 'site_web' => 'x'])->assertStatus(422);
    $this->post('/alertes', ['email' => 'pas-une-adresse'])->assertSessionHasErrors('email');
    expect(JobAlert::query()->count())->toBe(0);
});

it('envoie un nouvel avis une seule fois, aux seuls abonnés confirmés de la catégorie', function () {
    Mail::fake();
    $sante = Department::factory()->create();
    $posting = avis(PostingStatus::Publie, ['type' => 'offre', 'department_id' => $sante->id]);
    $alerte = fn (array $a) => JobAlert::query()->create(['token' => fake()->uuid(), 'confirmed_at' => now(), ...$a]);
    $alerte(['email' => 'tout@exemple.bj']);
    $alerte(['email' => 'offres@exemple.bj', 'posting_type' => 'offre']);
    $alerte(['email' => 'sante@exemple.bj', 'department_id' => $sante->id]);
    $alerte(['email' => 'stages@exemple.bj', 'posting_type' => 'stage']);
    $alerte(['email' => 'autre-dep@exemple.bj', 'department_id' => Department::factory()->create()->id]);
    $alerte(['email' => 'non-confirme@exemple.bj', 'confirmed_at' => null]);

    $this->artisan('recrutement:envoyer-alertes')->assertSuccessful();
    $this->artisan('recrutement:envoyer-alertes')->assertSuccessful();

    Mail::assertQueued(TemplateMail::class, 3);
    foreach (['tout@exemple.bj', 'offres@exemple.bj', 'sante@exemple.bj'] as $email) {
        Mail::assertQueued(TemplateMail::class, fn ($mail) => $mail->templateKey === 'nouvel_avis' && $mail->hasTo($email));
    }
    expect($posting->fresh()->alerts_sent_at)->not->toBeNull();
});

it('pose les en-têtes de sécurité sur les pages', function () {
    $this->get('/')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});
