<?php

namespace App\Console\Commands;

use App\Services\JobAlertService;
use Illuminate\Console\Command;

class SendJobAlerts extends Command
{
    protected $signature = 'recrutement:envoyer-alertes';

    protected $description = 'Envoie les nouveaux avis aux abonnés des alertes e-mail';

    public function handle(JobAlertService $alerts): int
    {
        $this->info($alerts->notifyNewPostings().' alerte(s) envoyée(s).');

        return self::SUCCESS;
    }
}
