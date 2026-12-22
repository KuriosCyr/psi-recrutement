<?php

use App\Services\QcmService;
use App\Services\SystemHealth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Tâches planifiées
|--------------------------------------------------------------------------
| À lancer chaque minute par le planificateur du serveur :
|   php artisan schedule:run
*/

Schedule::command('recrutement:cloturer-avis')->hourly()->withoutOverlapping();
Schedule::command('recrutement:envoyer-alertes')->hourly()->withoutOverlapping();
Schedule::command('recrutement:relancer-evaluateurs')->dailyAt('09:00');
Schedule::command('recrutement:rappels-convocations')->dailyAt('08:00');
Schedule::command('recrutement:anonymiser')->dailyAt('02:00');
Schedule::command('recrutement:purger-televersements')->dailyAt('03:00');

// Notes des QCM dont le temps est écoulé sans envoi.
Schedule::call(fn (QcmService $qcm) => $qcm->finalizeExpired())->name('qcm-expires')->everyFiveMinutes();

// Preuve de vie du planificateur, lue par l'état du système.
Schedule::call(fn () => Cache::forever(SystemHealth::HEARTBEAT, now()->timestamp))->name('preuve-de-vie')->everyMinute();
