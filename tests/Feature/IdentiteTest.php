<?php

use App\Mail\TemplateMail;

it('sert un vrai fichier pour chaque logo et chaque icône annoncés', function () {
    $posting = avis();
    $html = $this->get("/avis/{$posting->slug}")->assertOk()->getContent();
    preg_match_all('#(?:https?://[^"\\\\/]+)?/((?:images/)?[\w-]+\.(?:png|ico|svg))#', str_replace('\/', '/', $html), $found);

    expect($found[1])->toContain('images/logo-partage.png', 'images/logo-fond-blanc.png', 'favicon.ico', 'apple-touch-icon.png');
    foreach (array_unique($found[1]) as $file) {
        expect(public_path($file))->toBeReadableFile();
    }
    expect(public_path('images/logo.png'))->toBeReadableFile();
});

it('met le logo dans les PDF et les e-mails', function () {
    $pdf = view('pdf.base')->render();
    expect($pdf)->toContain('data:image/png;base64,')->not->toContain('emplacement');

    $mail = (new TemplateMail('candidature_recue', ['prenom' => 'Afi', 'poste' => 'Comptable', 'lien' => 'https://exemple.bj/suivi']))->render();
    expect($mail)->toContain('images/logo-fond-blanc.png')->toContain('4px solid #80a312');
});
