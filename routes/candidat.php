<?php

use App\Http\Controllers\Candidate\DashboardController;
use App\Http\Controllers\Candidate\DataController;
use App\Http\Controllers\Candidate\ProfileController;
use Illuminate\Support\Facades\Route;

// Espace candidat : compte connecté et adresse e-mail vérifiée.
Route::middleware(['auth:candidate', 'verified:candidat.verification.avis'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('tableau');
    Route::post('candidatures/{application}/desistement', [DashboardController::class, 'withdraw'])->name('desistement');

    Route::get('profil', [ProfileController::class, 'show'])->name('profil');
    Route::put('profil', [ProfileController::class, 'update'])->name('profil.update');
    Route::post('profil/documents', [ProfileController::class, 'storeDocument'])->name('documents.store');
    Route::delete('profil/documents/{id}', [ProfileController::class, 'destroyDocument'])->name('documents.destroy');
    Route::get('profil/documents/{id}', [ProfileController::class, 'download'])->name('documents.download');
    Route::post('profil/{section}', [ProfileController::class, 'storeItem'])->whereIn('section', ['diplomes', 'experiences', 'langues'])->name('profil.item.store');
    Route::delete('profil/{section}/{id}', [ProfileController::class, 'destroyItem'])->whereIn('section', ['diplomes', 'experiences', 'langues'])->name('profil.item.destroy');

    Route::get('donnees', [DataController::class, 'show'])->name('donnees');
    Route::get('donnees/export', [DataController::class, 'export'])->name('donnees.export');
    Route::delete('compte', [DataController::class, 'destroy'])->name('compte.destroy');
});
