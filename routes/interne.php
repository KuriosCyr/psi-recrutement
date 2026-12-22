<?php

use App\Http\Controllers\Internal\MicrosoftController;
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
    });
});
