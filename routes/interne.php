<?php

use App\Http\Controllers\Internal\ApplicationController;
use App\Http\Controllers\Internal\CommitteeController;
use App\Http\Controllers\Internal\DocumentController;
use App\Http\Controllers\Internal\EvaluationController;
use App\Http\Controllers\Internal\JobPostingController;
use App\Http\Controllers\Internal\MicrosoftController;
use App\Http\Controllers\Internal\RecruitmentRequestController;
use App\Http\Controllers\Internal\ScreeningController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Espace interne du personnel (guard « web »)
|--------------------------------------------------------------------------
*/

Route::prefix('interne')->group(function () {
    Route::redirect('/', '/interne/tableau-de-bord');

    Route::middleware('guest:web')->group(function () {
        Route::get('auth/microsoft', [MicrosoftController::class, 'redirect'])->name('microsoft.redirect');
        Route::get('auth/microsoft/retour', [MicrosoftController::class, 'callback'])->name('microsoft.callback');
    });

    Route::middleware(['auth:web', 'staff'])->group(function () {
        Route::inertia('tableau-de-bord', 'Dashboard')->name('dashboard');

        // 1. Demandes de recrutement
        Route::resource('demandes', RecruitmentRequestController::class)->except('destroy');
        Route::post('demandes/{demande}/soumettre', [RecruitmentRequestController::class, 'submit'])->name('demandes.submit');
        Route::post('demandes/{demande}/decision', [RecruitmentRequestController::class, 'decide'])->name('demandes.decide');
        Route::post('demandes/{demande}/avis', [RecruitmentRequestController::class, 'convert'])->name('demandes.convert');
        Route::get('demandes/{demande}/tdr', [RecruitmentRequestController::class, 'tor'])->name('demandes.tor');

        // 2. Avis de recrutement
        Route::resource('avis', JobPostingController::class)->except('destroy')->parameters(['avis' => 'posting']);
        Route::post('avis/{posting}/etape', [JobPostingController::class, 'transition'])->name('avis.transition');

        // 4. Traitement des dossiers
        Route::get('avis/{posting}/dossiers', [ApplicationController::class, 'index'])->name('dossiers.index');
        Route::get('avis/{posting}/dossiers/saisie', [ApplicationController::class, 'create'])->name('dossiers.create');
        Route::post('avis/{posting}/dossiers', [ApplicationController::class, 'store'])->name('dossiers.store');
        Route::post('avis/{posting}/dossiers/actions', [ApplicationController::class, 'bulk'])->name('dossiers.bulk');
        Route::get('avis/{posting}/dossiers/export', [ApplicationController::class, 'export'])->name('dossiers.export');
        Route::get('dossiers/{application}', [ApplicationController::class, 'show'])->name('dossiers.show');
        Route::post('dossiers/{application}/statut', [ApplicationController::class, 'transition'])->name('dossiers.transition');
        Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');

        // 5. Comité, grille et présélection (RH)
        Route::get('avis/{posting}/comite', [CommitteeController::class, 'show'])->name('comite.show');
        Route::post('avis/{posting}/comite', [CommitteeController::class, 'storeMember'])->name('comite.store');
        Route::delete('avis/{posting}/comite/{member}', [CommitteeController::class, 'destroyMember'])->name('comite.destroy');
        Route::put('avis/{posting}/grille', [CommitteeController::class, 'saveGrid'])->name('grille.save');
        Route::post('avis/{posting}/conflits/{declaration}/lever', [CommitteeController::class, 'liftConflict'])->name('conflits.lever');
        Route::get('avis/{posting}/preselection', [ScreeningController::class, 'show'])->name('preselection.show');
        Route::post('avis/{posting}/preselection/valider', [ScreeningController::class, 'validateShortlist'])->name('preselection.valider');
        Route::post('avis/{posting}/preselection/relances', [ScreeningController::class, 'remind'])->name('preselection.relances');

        // 5 bis. Espace du membre de comité (évaluation à l'aveugle)
        Route::get('evaluations', [EvaluationController::class, 'index'])->name('evaluations.index');
        Route::get('avis/{posting}/evaluation', [EvaluationController::class, 'posting'])->name('evaluations.posting');
        Route::post('avis/{posting}/evaluation/conflits', [EvaluationController::class, 'declare'])->name('evaluations.declare');
        Route::get('evaluation/{application}', [EvaluationController::class, 'show'])->name('evaluations.show');
        Route::post('evaluation/{application}', [EvaluationController::class, 'store'])->name('evaluations.store');
    });
});
