<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:web', 'staff'])->prefix('interne')->group(function () {
    Route::redirect('reglages', '/interne/reglages/profil');

    Route::get('reglages/profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('reglages/profil', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth:web', 'staff'])->prefix('interne')->group(function () {

    Route::get('reglages/securite', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('reglages/mot-de-passe', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('reglages/apparence', 'settings/Appearance')->name('appearance.edit');
});
