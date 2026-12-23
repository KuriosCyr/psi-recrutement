{{-- Page d'erreur autonome : elle doit s'afficher même si l'interface compilée ou la base est indisponible. --}}
@php
    $interne = request()->is('interne', 'interne/*');
    $accueil = $interne ? '/interne/tableau-de-bord' : '/';
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titre }} — PSI Bénin Recrutement</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; border-top: 4px solid #80a312; box-sizing: border-box; padding: 24px; font-family: ui-sans-serif, system-ui, 'Segoe UI', Roboto, Arial, sans-serif; color: #171717; background: #fff; }
        main { max-width: 30rem; text-align: center; }
        img { width: 80px; height: 80px; }
        h1 { font-size: 1.35rem; color: #5a720d; margin: 1.25rem 0 .5rem; }
        p { line-height: 1.6; margin: 0 0 1rem; }
        .code { font-size: .8rem; color: #666; }
        .bouton { display: inline-block; padding: .65rem 1.25rem; border-radius: 6px; background: #5a720d; color: #fff; text-decoration: none; font-weight: 500; }
        .bouton:focus-visible { outline: 3px solid #f29400; outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <img src="/images/logo.png" alt="PSI Bénin">
        <h1>{{ $titre }}</h1>
        <p>{{ $texte }}</p>
        @unless ($sansLien ?? false)
            <p><a class="bouton" href="{{ $accueil }}">{{ $interne ? 'Retour au tableau de bord' : 'Voir les avis de recrutement' }}</a></p>
        @endunless
        <p class="code">Code {{ $code }}</p>
    </main>
</body>
</html>
