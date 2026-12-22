<?php

use App\Enums\ApplicationStatus;
use App\Enums\PostingStatus;
use App\Enums\PublicStatus;
use App\Models\Application;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Support\EmailTemplates;

it('normalise les numéros béninois pour comparer les doublons', function (?string $input, ?string $expected) {
    expect(Application::normalizePhone($input))->toBe($expected);
})->with([
    ['+229 01 97 12 34 56', '0197123456'],
    ['00229 01 97 12 34 56', '0197123456'],
    ['01 97 12 34 56', '0197123456'],
    ['01-97-12-34-56', '0197123456'],
    ['229 97 12 34 56', '97123456'],
    ['', null],
    [null, null],
]);

it('renvoie la valeur par défaut d\'un paramètre puis la valeur enregistrée', function () {
    expect(Setting::get('duree_conservation_mois'))->toBe(24);
    Setting::put('duree_conservation_mois', 36);
    expect((int) Setting::get('duree_conservation_mois'))->toBe(36)
        ->and(Setting::get('inconnu', 'x'))->toBe('x');
});

it('remplace les variables d\'un gabarit d\'e-mail', function () {
    $template = new EmailTemplate(['subject' => 'Bonjour {{ prenom }}', 'body' => 'Poste : {{poste}} — {{ absent }}']);
    expect($template->render(['prenom' => 'Afi', 'poste' => 'Comptable']))
        ->toBe(['subject' => 'Bonjour Afi', 'body' => 'Poste : Comptable — ']);
});

it('utilise le gabarit par défaut tant que l\'administrateur ne l\'a pas modifié', function () {
    expect(EmailTemplates::find('convocation')->exists)->toBeFalse();
    EmailTemplates::sync();
    EmailTemplate::query()->where('key', 'convocation')->update(['subject' => 'Objet modifié']);
    expect(EmailTemplates::find('convocation')->subject)->toBe('Objet modifié')
        ->and(EmailTemplate::query()->count())->toBe(count(EmailTemplates::defaults()));
});

it('ne montre au candidat qu\'un statut public simplifié', function (ApplicationStatus $status, PublicStatus $expected) {
    expect(dossier(avis(PostingStatus::Deliberation), $status)->publicStatus())->toBe($expected);
})->with([
    [ApplicationStatus::Recue, PublicStatus::Recue],
    [ApplicationStatus::EnExamen, PublicStatus::EnCours],
    [ApplicationStatus::Ecarte, PublicStatus::EnCours],
    [ApplicationStatus::Preselectionne, PublicStatus::EnCours],
    [ApplicationStatus::Convoque, PublicStatus::Convoque],
    [ApplicationStatus::Retenu, PublicStatus::EnCours],
    [ApplicationStatus::NonRetenu, PublicStatus::EnCours],
    [ApplicationStatus::Desiste, PublicStatus::Clos],
]);

it('passe le statut public à « clos » une fois la décision notifiée ou l\'avis terminé', function () {
    $notifie = dossier(avis(), ApplicationStatus::NonRetenu, ['decision_notified_at' => now()]);
    $termine = dossier(avis(PostingStatus::Termine), ApplicationStatus::Ecarte);

    expect($notifie->publicStatus())->toBe(PublicStatus::Clos)
        ->and($termine->publicStatus())->toBe(PublicStatus::Clos);
});
