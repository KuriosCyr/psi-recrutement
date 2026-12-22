@extends('pdf.base')
@section('title', $posting->title)
@section('footer', "Avis {$posting->reference}")
@section('content')
    <p class="petit">{{ $detail['type'] }} — Référence {{ $posting->reference }}</p>
    <h1>{{ $posting->title }}</h1>
    <table>
        <tr><th style="width:30%">Type de contrat</th><td>{{ $detail['contract'] }}</td></tr>
        <tr><th>Lieu d'affectation</th><td>{{ $posting->location }}</td></tr>
        @if ($detail['department'])<tr><th>Département</th><td>{{ $detail['department'] }}</td></tr>@endif
        <tr><th>Nombre de postes</th><td>{{ $posting->positions_count }}</td></tr>
        <tr><th>Date limite de candidature</th><td>{{ $posting->closes_at?->translatedFormat('j F Y à H\hi') ?? 'Non précisée' }}</td></tr>
    </table>
    <h2>Description du poste</h2>
    {!! $detail['description_html'] !!}
    @if ($detail['profile_html'])
        <h2>Profil recherché</h2>
        {!! $detail['profile_html'] !!}
    @endif
    <h2>Comment postuler</h2>
    <p>Candidature en ligne uniquement : {{ $detail['url'] }}</p>
    <p class="petit">PSI Bénin ne demande aucun frais aux candidats, à aucune étape du recrutement.</p>
@endsection
