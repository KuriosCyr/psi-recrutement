<?php

use App\Http\Controllers\Publique\ApplyController;
use App\Http\Controllers\Publique\CareersController;
use App\Http\Controllers\Publique\JobAlertController;
use App\Http\Controllers\Publique\QcmController;
use App\Http\Controllers\Publique\UploadController;
use App\Http\Middleware\Honeypot;
use Illuminate\Support\Facades\Route;

Route::get('/', [CareersController::class, 'index'])->name('carrieres.index');
Route::get('avis/{slug}', [CareersController::class, 'show'])->name('carrieres.show');
Route::get('avis/{slug}/pdf', [CareersController::class, 'pdf'])->middleware('throttle:20,1')->name('carrieres.pdf');
Route::get('sitemap.xml', [CareersController::class, 'sitemap'])->name('sitemap');
Route::inertia('confidentialite', 'public/Confidentialite')->name('confidentialite');

Route::post('alertes', [JobAlertController::class, 'store'])->middleware([Honeypot::class, 'throttle:alertes'])->name('alertes.store');
Route::get('alertes/confirmer/{token}', [JobAlertController::class, 'confirm'])->name('alertes.confirmer');
Route::get('alertes/desabonner/{token}', [JobAlertController::class, 'unsubscribe'])->name('alertes.desabonner');

// Candidature en ligne (avec ou sans compte) et suivi par lien personnel
Route::get('avis/{slug}/postuler', [ApplyController::class, 'create'])->name('candidature.create');
Route::post('avis/{slug}/postuler', [ApplyController::class, 'store'])->middleware([Honeypot::class, 'throttle:candidature'])->name('candidature.store');
Route::post('televersements', [UploadController::class, 'store'])->middleware('throttle:televersement')->name('televersements.store');
Route::get('suivi/{reference}/{token}', [ApplyController::class, 'tracking'])->middleware('throttle:30,1')->name('suivi.show');
Route::post('suivi/{reference}/{token}/desistement', [ApplyController::class, 'withdraw'])->middleware('throttle:6,1')->name('suivi.withdraw');

// QCM en ligne : lien personnel reçu dans la convocation
Route::get('qcm/{token}', [QcmController::class, 'show'])->middleware('throttle:qcm')->name('qcm.show');
Route::post('qcm/{token}/demarrer', [QcmController::class, 'start'])->middleware('throttle:qcm')->name('qcm.start');
Route::post('qcm/{token}/reponses', [QcmController::class, 'submit'])->middleware('throttle:qcm')->name('qcm.submit');
Route::put('qcm/{token}/reponses', [QcmController::class, 'draft'])->middleware('throttle:qcm')->name('qcm.draft');
