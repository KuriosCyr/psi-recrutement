<?php

use App\Http\Controllers\Candidate\AuthController;
use App\Http\Middleware\Honeypot;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Portail public et espace candidat (guard « candidate »)
|--------------------------------------------------------------------------
| L'espace interne du personnel est dans routes/interne.php (préfixe /interne).
*/

require __DIR__.'/public.php';

Route::prefix('candidat')->name('candidat.')->group(function () {
    Route::middleware('guest:candidate')->group(function () {
        Route::get('inscription', [AuthController::class, 'showRegister'])->name('inscription');
        Route::post('inscription', [AuthController::class, 'register'])->middleware([Honeypot::class, 'throttle:candidat-inscription']);
        Route::get('connexion', [AuthController::class, 'showLogin'])->name('connexion');
        Route::post('connexion', [AuthController::class, 'login'])->middleware('throttle:candidat-connexion');
        Route::get('mot-de-passe-oublie', [AuthController::class, 'showForgot'])->name('mdp.oublie');
        Route::post('mot-de-passe-oublie', [AuthController::class, 'sendResetLink'])->middleware('throttle:candidat-inscription');
        Route::get('reinitialiser/{token}', [AuthController::class, 'showReset'])->name('mdp.reinitialiser');
        Route::post('reinitialiser', [AuthController::class, 'reset'])->name('mdp.enregistrer')->middleware('throttle:candidat-inscription');
    });

    Route::get('verification/{id}/{hash}', [AuthController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verifier');

    Route::middleware('auth:candidate')->group(function () {
        Route::post('deconnexion', [AuthController::class, 'logout'])->name('deconnexion');
        Route::get('verification', [AuthController::class, 'verificationNotice'])->name('verification.avis');
        Route::post('verification/renvoyer', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:3,1')->name('verification.renvoyer');
    });

    require __DIR__.'/candidat.php';
});

require __DIR__.'/interne.php';
require __DIR__.'/settings.php';
