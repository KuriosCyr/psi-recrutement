@extends('pdf.base')
@section('title', "PV de recrutement — {$r['posting']['reference']}")
@section('footer', "PV de recrutement {$r['posting']['reference']} — version {$r['version']}")
@section('content')
    @php
        $n = fn ($v) => $v === null ? '—' : (is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',') : $v);
        $s = $r['method']['settings'];
    @endphp
    <p class="petit">Version {{ $r['version'] }} — générée le {{ $r['generated_at'] }} par {{ $r['generated_by'] }}</p>
    <h1>Procès-verbal de recrutement</h1>
    <p><strong>{{ $r['posting']['title'] }}</strong> — {{ $r['posting']['type'] }} — Référence {{ $r['posting']['reference'] }}</p>

    <h2>1. Poste</h2>
    <table>
        <tr><th style="width:30%">Intitulé</th><td>{{ $r['posting']['title'] }}</td></tr>
        <tr><th>Type de contrat</th><td>{{ $r['posting']['contract'] }}</td></tr>
        <tr><th>Lieu d'affectation</th><td>{{ $r['posting']['location'] }}</td></tr>
        @if ($r['posting']['department'])<tr><th>Département</th><td>{{ $r['posting']['department'] }}</td></tr>@endif
        <tr><th>Nombre de postes</th><td>{{ $r['posting']['positions_count'] }}</td></tr>
    </table>

    <h2>2. Comité de recrutement</h2>
    <table>
        <thead><tr><th>Nom</th><th>Fonction</th><th>Rôle au comité</th></tr></thead>
        <tbody>
        @forelse ($r['committee'] as $m)
            <tr><td>{{ $m['name'] }}</td><td>{{ $m['job_title'] ?? '—' }}</td><td>{{ $m['role'] }}</td></tr>
        @empty
            <tr><td colspan="3">Aucun membre enregistré.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h3>Conflits d'intérêts</h3>
    @if ($r['conflicts'])
        <table>
            <thead><tr><th>Membre</th><th>Candidat concerné</th><th>Suite donnée</th></tr></thead>
            <tbody>
            @foreach ($r['conflicts'] as $c)
                <tr><td>{{ $c['member'] }}</td><td>{{ $c['candidate'] }}<br><span class="petit">{{ $c['reference'] }}</span></td><td>{{ $c['outcome'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @else
        <p>Aucun conflit d'intérêts n'a été déclaré par les membres du comité.</p>
    @endif

    <h2>3. Chronologie</h2>
    <table>
        @foreach ($r['chronology'] as $e)
            <tr><th style="width:18%">{{ $e['date'] }}</th><td>{{ $e['label'] }}</td></tr>
        @endforeach
    </table>

    <h2>4. Statistiques</h2>
    <table>
        <tr><th style="width:40%">Dossiers reçus</th><td class="n">{{ $r['stats']['received'] }}</td></tr>
        @foreach ($r['stats']['by_source'] as $source => $count)
            <tr><td>&nbsp;&nbsp;dont source « {{ $source }} »</td><td class="n">{{ $count }}</td></tr>
        @endforeach
        <tr><th>Dossiers écartés à la présélection</th><td class="n">{{ $r['stats']['screened_out'] }}</td></tr>
        <tr><th>Désistements</th><td class="n">{{ $r['stats']['withdrawn'] }}</td></tr>
        <tr><th>Candidats présélectionnés</th><td class="n">{{ $r['stats']['shortlisted'] }}</td></tr>
        <tr><th>Candidats convoqués aux épreuves</th><td class="n">{{ $r['stats']['convoked'] }}</td></tr>
        <tr><th>Candidats retenus</th><td class="n">{{ $r['stats']['retained'] }}</td></tr>
        <tr><th>Liste de réserve</th><td class="n">{{ $r['stats']['reserve'] }}</td></tr>
    </table>
    <h3>Répartition femmes / hommes par étape</h3>
    <table>
        <thead><tr><th>Étape</th><th class="n">Total</th><th class="n">Femmes</th><th class="n">Hommes</th><th class="n">Non précisé</th><th class="n">Taux de femmes</th></tr></thead>
        <tbody>
        @foreach ($r['stats']['gender'] as $stage => $g)
            <tr><td>{{ $stage }}</td><td class="n">{{ $g['total'] }}</td><td class="n">{{ $g['femmes'] }}</td><td class="n">{{ $g['hommes'] }}</td><td class="n">{{ $g['non_precise'] }}</td><td class="n">{{ $g['taux_femmes'] === null ? '—' : $n($g['taux_femmes']).' %' }}</td></tr>
        @endforeach
        </tbody>
    </table>

    <h2>5. Méthode et grilles</h2>
    <ul>
        <li>Critère éliminatoire : dossier écarté si la majorité des évaluateurs répond « non » ; en cas d'égalité, arbitrage.</li>
        <li>Présélection sur 100 : moyenne des évaluateurs par critère, ramenée au barème, pondérée. Seuil de présélection : {{ $n($s['seuil_preselection']) }}/100.</li>
        <li>Épreuves sur 100 : notes ramenées au barème et pondérées. Absent = 0. Note sous le seuil d'une épreuve = non classable.</li>
        <li>Note finale = présélection × {{ $n($s['poids_preselection']) }} % + épreuves × {{ $n($s['poids_epreuves']) }} %.</li>
        <li>Ex aequo : même rang. Évaluation à l'aveugle : chaque membre note sans voir les notes des autres.@if ($r['late_hr_evaluators']) <strong>Exception : {{ implode(', ', $r['late_hr_evaluators']) }}, membre de l'équipe RH, a rejoint le jury après les premières notes et a pu les consulter.</strong>@endif</li>
    </ul>
    <h3>Grille de présélection</h3>
    <table>
        <thead><tr><th>Critère</th><th>Type</th><th class="n">Barème</th><th class="n">Poids</th><th>Consigne</th></tr></thead>
        <tbody>
        @forelse ($r['method']['criteria'] as $c)
            <tr><td>{{ $c['label'] }}</td><td>{{ $c['type'] }}</td><td class="n">{{ $n($c['max_score']) }}</td><td class="n">{{ $n($c['weight']) }}</td><td class="petit">{{ $c['guidance'] }}</td></tr>
        @empty
            <tr><td colspan="5">Aucune grille.</td></tr>
        @endforelse
        </tbody>
    </table>
    <h3>Épreuves</h3>
    <table>
        <thead><tr><th>Épreuve</th><th>Type</th><th>Date</th><th class="n">Barème</th><th class="n">Poids</th><th class="n">Seuil éliminatoire</th></tr></thead>
        <tbody>
        @forelse ($r['method']['tests'] as $t)
            <tr><td>{{ $t['title'] }}</td><td>{{ $t['type'] }}</td><td>{{ $t['date'] ?? '—' }}</td><td class="n">{{ $n($t['max_score']) }}</td><td class="n">{{ $n($t['weight']) }}</td><td class="n">{{ $n($t['threshold']) }}</td></tr>
        @empty
            <tr><td colspan="6">Aucune épreuve.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>6. Classement complet</h2>
    <table class="classement">
        <thead>
            <tr>
                <th class="n">Rang</th><th>Candidat</th><th class="n">Présél. /100</th>
                @foreach ($r['method']['tests'] as $t)<th class="n">{{ $t['title'] }} /{{ $n($t['max_score']) }}</th>@endforeach
                <th class="n">Épreuves /100</th><th class="n">Finale /100</th><th>Décision</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($r['ranking'] as $row)
            <tr>
                <td class="n">{{ $row['rank'] ?? ($row['classable'] ? '—' : 'NC') }}</td>
                <td>{{ $row['name'] }}<br><span class="petit">{{ $row['reference'] }}</span></td>
                <td class="n">{{ $n($row['screening']) }}</td>
                @foreach ($r['method']['tests'] as $t)<td class="n">{{ $n($row['tests'][$t['id']] ?? null) }}</td>@endforeach
                <td class="n">{{ $n($row['tests_score']) }}</td>
                <td class="n"><strong>{{ $n($row['final']) }}</strong></td>
                <td>{{ $row['status_label'] }}@if ($row['reserve_rank']) n° {{ $row['reserve_rank'] }}@endif
                    @if (! $row['classable'])<br><span class="petit">Non classable : sous le seuil ou absent ({{ implode(', ', $row['reasons']) }})</span>@endif
                    @if ($row['missing'])<br><span class="petit">Notes incomplètes ({{ implode(', ', $row['missing']) }})</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="{{ 6 + count($r['method']['tests']) }}">Aucun candidat présélectionné.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p class="petit">NC = non classable. « — » = note manquante. Le classement est figé à la date de génération de cette version.</p>

    <h2>7. Recommandation du comité</h2>
    <p style="white-space: pre-line">{{ $r['recommendation'] }}</p>

    <h2>8. Signatures</h2>
    <table class="signature">
        @foreach (collect($r['committee'])->where('role', '!=', 'Observateur')->chunk(3) as $line)
            <tr>
                @foreach ($line as $m)
                    <td style="width:33%">{{ $m['role'] }}<br><strong>{{ $m['name'] }}</strong></td>
                @endforeach
                @for ($i = $line->count(); $i < 3; $i++)<td style="width:33%"></td>@endfor
            </tr>
        @endforeach
    </table>
    <table class="signature"><tr><td style="width:50%">Le Directeur / la Directrice des Ressources humaines<br><span class="petit">Date et signature</span></td><td>Le Représentant / la Représentante de PSI Bénin<br><span class="petit">Date et signature</span></td></tr></table>
@endsection
