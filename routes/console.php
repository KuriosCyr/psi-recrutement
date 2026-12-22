<?php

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
