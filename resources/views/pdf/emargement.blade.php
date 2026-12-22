@extends('pdf.base')
@section('title', "Émargement — {$test->title}")
@section('footer', "Liste d'émargement — {$posting->reference}")
@section('content')
    <h1>Liste d'émargement</h1>
    <table>
        <tr><th style="width:25%">Avis</th><td>{{ $posting->title }} ({{ $posting->reference }})</td></tr>
        <tr><th>Épreuve</th><td>{{ $test->title }} — {{ $test->type->label() }}</td></tr>
        <tr><th>Date et heure</th><td>{{ $test->scheduled_at?->translatedFormat('l j F Y à H\hi') ?? 'À préciser' }}</td></tr>
        <tr><th>Lieu</th><td>{{ $test->location ?: ($test->visio_link ?: 'À préciser') }}</td></tr>
    </table>
    <table>
        <thead><tr><th style="width:5%">N°</th><th style="width:30%">Nom et prénom(s)</th><th style="width:15%">Dossier</th><th style="width:20%">Pièce d'identité (n°)</th><th>Signature</th></tr></thead>
        <tbody>
        @forelse ($rows as $i => $row)
            <tr style="height:26pt"><td class="n">{{ $i + 1 }}</td><td>{{ $row->application->full_name }}</td><td>{{ $row->application->reference }}</td><td></td><td></td></tr>
        @empty
            <tr><td colspan="5">Aucun candidat convoqué.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p class="petit">{{ $rows->count() }} candidat(s) convoqué(s). Les absents sont à reporter dans la plateforme après l'épreuve.</p>
    <table class="signature"><tr><td style="width:50%">Nom et signature du surveillant :</td><td>Observations :</td></tr></table>
@endsection
