<?php

namespace App\Console\Commands;

use App\Services\QcmService;
use App\Services\TestService;
use Illuminate\Console\Command;

class SendConvocationReminders extends Command
{
    protected $signature = 'recrutement:rappels-convocations';

    protected $description = 'Envoie un rappel aux candidats convoqués à une épreuve le lendemain';

    public function handle(TestService $tests, QcmService $qcm): int
    {
        $this->info($tests->sendReminders().' rappel(s) envoyé(s).');
        $qcm->finalizeExpired();

        return self::SUCCESS;
    }
}
