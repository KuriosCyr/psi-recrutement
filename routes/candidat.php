<?php

use Illuminate\Support\Facades\Route;

// Espace candidat : compte connecté et adresse e-mail vérifiée.
Route::middleware(['auth:candidate', 'verified:candidat.verification.avis'])->group(function () {
    Route::inertia('/', 'candidat/Tableau')->name('tableau');
});
