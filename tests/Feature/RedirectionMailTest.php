<?php

use App\Mail\TemplatePreview;
use App\Models\EmailTemplate;
use App\Providers\AppServiceProvider;
use App\Services\Notifier;
use App\Services\SystemHealth;
use App\Support\EmailTemplates;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;

/** Applique MAIL_ALWAYS_TO comme au démarrage de l'application. */
function redirigerVers(?string $address): void
{
    config(['mail.default' => 'array', 'mail.always_to' => $address]);
    app('mail.manager')->forgetMailers();
    app()->getProvider(AppServiceProvider::class)->configureMail();
}

/** @return array<int, array{to: list<string>, cc: list<string>, bcc: list<string>}> */
function envoyes(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
        ->map(fn (SentMessage $m) => collect(['to', 'cc', 'bcc'])->mapWithKeys(fn ($champ) => [
            $champ => array_map(fn ($a) => $a->getAddress(), $m->getOriginalMessage()->{'get'.ucfirst($champ)}()),
        ])->all())->values()->all();
}

function ligneRedirection(): ?array
{
    return collect(app(SystemHealth::class)->checks())->firstWhere('label', 'Redirection des e-mails');
}

it('envoie tous les e-mails à MAIL_ALWAYS_TO, sans copie ni copie cachée', function () {
    redirigerVers('essais@psi-benin.test');
    EmailTemplates::sync();

    Notifier::send('koffi.adjovi@gmail.com', EmailTemplate::query()->value('key'), EmailTemplates::SAMPLE);
    Mail::to('aicha.bello@outlook.fr')->cc('copie@yahoo.fr')->bcc('cachee@gmail.com')->send(new TemplatePreview('Sujet', '<p>Texte</p>'));

    expect(envoyes())->toHaveCount(2)
        ->each->toBe(['to' => ['essais@psi-benin.test'], 'cc' => [], 'bcc' => []]);
});

it('ne change rien quand MAIL_ALWAYS_TO est vide', function () {
    redirigerVers(null);
    EmailTemplates::sync();

    Notifier::send('koffi.adjovi@gmail.com', EmailTemplate::query()->value('key'), EmailTemplates::SAMPLE);

    expect(envoyes())->toBe([['to' => ['koffi.adjovi@gmail.com'], 'cc' => [], 'bcc' => []]])
        ->and(ligneRedirection())->toBeNull();
});

it('redirige aussi l\'e-mail d\'essai de l\'administrateur', function () {
    redirigerVers('essais@psi-benin.test');
    EmailTemplates::sync();

    $this->actingAs(admin())->post('/interne/admin/gabarits/'.EmailTemplate::query()->value('id').'/essai', ['subject' => 'Essai', 'body' => 'Texte'])
        ->assertRedirect()->assertSessionHas('success');

    expect(envoyes())->toBe([['to' => ['essais@psi-benin.test'], 'cc' => [], 'bcc' => []]]);
});

it('signale la redirection dans l\'état du système, en erreur en production', function () {
    config(['mail.always_to' => 'essais@psi-benin.test']);
    expect(ligneRedirection())->level->toBe('attention')->detail->toContain('essais@psi-benin.test');

    app()->detectEnvironment(fn () => 'production');
    expect(ligneRedirection()['level'])->toBe('erreur');
});

it('signale une adresse de redirection invalide', function () {
    config(['mail.always_to' => 'pas-une-adresse']);
    expect(ligneRedirection()['level'])->toBe('erreur');
});
