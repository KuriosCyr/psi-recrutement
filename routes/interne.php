<?php

use App\Http\Controllers\Internal\Admin\SettingsController;
use App\Http\Controllers\Internal\Admin\UserController;
use App\Http\Controllers\Internal\ApplicationController;
use App\Http\Controllers\Internal\CommitteeController;
use App\Http\Controllers\Internal\DashboardController;
use App\Http\Controllers\Internal\DocumentController;
use App\Http\Controllers\Internal\EvaluationController;
use App\Http\Controllers\Internal\InterviewController;
use App\Http\Controllers\Internal\JobPostingController;
use App\Http\Controllers\Internal\MicrosoftController;
use App\Http\Controllers\Internal\QcmQuestionController;
use App\Http\Controllers\Internal\RecruitmentRequestController;
use App\Http\Controllers\Internal\ReportController;
use App\Http\Controllers\Internal\ScreeningController;
use App\Http\Controllers\Internal\SynthesisController;
use App\Http\Controllers\Internal\TestController;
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
        Route::get('tableau-de-bord', [DashboardController::class, 'index'])->name('dashboard');

        // 8. Pilotage (RH/DRH)
        Route::get('pilotage', [DashboardController::class, 'pilotage'])->name('pilotage');
        Route::get('pilotage/export', [DashboardController::class, 'export'])->name('pilotage.export');

        // 9. Administration
        Route::prefix('admin')->name('admin.')->middleware('can:admin')->group(function () {
            Route::get('utilisateurs', [UserController::class, 'index'])->name('users.index');
            Route::post('utilisateurs', [UserController::class, 'store'])->name('users.store');
            Route::put('utilisateurs/{user}', [UserController::class, 'update'])->name('users.update');
            Route::get('gabarits', [SettingsController::class, 'templates'])->name('templates');
            Route::put('gabarits/{template}', [SettingsController::class, 'updateTemplate'])->name('templates.update');
            Route::post('gabarits/{template}/apercu', [SettingsController::class, 'previewTemplate'])->name('templates.preview');
            Route::post('gabarits/{template}/essai', [SettingsController::class, 'testTemplate'])->middleware('throttle:10,1')->name('templates.test');
            Route::get('parametres', [SettingsController::class, 'settings'])->name('settings');
            Route::put('parametres', [SettingsController::class, 'updateSettings'])->name('settings.update');
        });
        Route::get('admin/audit', [SettingsController::class, 'audit'])->middleware('can:audit')->name('admin.audit');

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

        // 6. Épreuves (RH)
        Route::get('avis/{posting}/epreuves', [TestController::class, 'index'])->name('epreuves.index');
        Route::post('avis/{posting}/epreuves', [TestController::class, 'store'])->name('epreuves.store');
        Route::get('epreuves/{test}', [TestController::class, 'show'])->name('epreuves.show');
        Route::put('epreuves/{test}', [TestController::class, 'update'])->name('epreuves.update');
        Route::delete('epreuves/{test}', [TestController::class, 'destroy'])->name('epreuves.destroy');
        Route::post('epreuves/{test}/convocations', [TestController::class, 'convoke'])->name('epreuves.convoke');
        Route::put('epreuves/{test}/notes', [TestController::class, 'saveResults'])->name('epreuves.results');
        Route::get('epreuves/{test}/emargement', [TestController::class, 'attendance'])->name('epreuves.attendance');
        Route::put('epreuves/{test}/questions', [TestController::class, 'saveInterviewQuestions'])->name('epreuves.questions');
        Route::put('epreuves/{test}/qcm', [TestController::class, 'saveQcm'])->name('epreuves.qcm');
        Route::resource('qcm-questions', QcmQuestionController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['qcm-questions' => 'question']);

        // 7. Synthèse, décisions, rapport final, export SIRH
        Route::get('avis/{posting}/synthese', [SynthesisController::class, 'show'])->name('synthese.show');
        Route::post('avis/{posting}/synthese/decisions', [SynthesisController::class, 'decide'])->name('synthese.decide');
        Route::post('avis/{posting}/synthese/notifications', [SynthesisController::class, 'notify'])->name('synthese.notify');
        Route::get('dossiers/{application}/export-sirh.json', [SynthesisController::class, 'hiredJson'])->name('dossiers.sirh.json');
        Route::get('dossiers/{application}/export-sirh.xlsx', [SynthesisController::class, 'hiredXlsx'])->name('dossiers.sirh.xlsx');
        Route::get('avis/{posting}/rapports', [ReportController::class, 'index'])->name('rapports.index');
        Route::post('avis/{posting}/rapports', [ReportController::class, 'store'])->name('rapports.store');
        Route::get('rapports/{report}/pdf', [ReportController::class, 'download'])->name('rapports.download');
        Route::post('rapports/{report}/valider', [ReportController::class, 'validateReport'])->name('rapports.validate');

        // 6 bis. Grilles d'entretien (membres du comité)
        Route::get('avis/{posting}/entretiens', [InterviewController::class, 'index'])->name('entretiens.index');
        Route::get('epreuves/{test}/entretien/{application}', [InterviewController::class, 'show'])->name('entretiens.show');
        Route::post('epreuves/{test}/entretien/{application}', [InterviewController::class, 'store'])->name('entretiens.store');
    });
});
