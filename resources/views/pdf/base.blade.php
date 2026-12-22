<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 22mm 16mm 20mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #1a1a1a; line-height: 1.35; }
        h1 { font-size: 15pt; margin: 0 0 4pt; color: #5a720d; }
        h2 { font-size: 11.5pt; margin: 14pt 0 5pt; color: #5a720d; border-bottom: 1px solid #d5dfb8; padding-bottom: 2pt; }
        h3 { font-size: 10.5pt; margin: 9pt 0 3pt; }
        table { width: 100%; border-collapse: collapse; margin: 4pt 0 8pt; }
        th, td { border: 1px solid #b9c2cc; padding: 3pt 5pt; text-align: left; vertical-align: top; }
        th { background: #f1f5e4; font-size: 9pt; }
        td.n, th.n { text-align: right; white-space: nowrap; }
        .entete { border-bottom: 2px solid #80a312; padding-bottom: 6pt; margin-bottom: 10pt; }
        .entete td { border: 0; padding: 0; }
        .logo { width: 46pt; height: 46pt; margin-bottom: 5pt; }
        .petit { font-size: 8.5pt; color: #555; }
        .pied { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 8pt; color: #666; text-align: center; }
        .classement { font-size: 8pt; }
        .classement th { white-space: normal; font-size: 7pt; }
        .classement th, .classement td { padding: 3pt; }
        .classement .petit { font-size: 7pt; }
        .signature td { height: 55pt; }
        ul { margin: 2pt 0 6pt 14pt; padding: 0; }
        p { margin: 0 0 6pt; }
    </style>
</head>
<body>
    <div class="pied">@yield('footer', config('app.name')) — document généré le {{ now()->format('d/m/Y à H:i') }}</div>
    <table class="entete"><tr>
        <td><img class="logo" alt="PSI Bénin" src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('images/logo-fond-blanc.png'))) }}"></td>
        <td style="text-align:right" class="petit">PSI Bénin — Ressources humaines<br>Cotonou, Bénin</td>
    </tr></table>
    @yield('content')
</body>
</html>
