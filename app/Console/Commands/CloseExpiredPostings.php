<?php

namespace App\Console\Commands;

use App\Services\PostingWorkflow;
use Illuminate\Console\Command;

class CloseExpiredPostings extends Command
{
    protected $signature = 'recrutement:cloturer-avis';

    protected $description = 'Clôt automatiquement les avis dont la date limite est passée';

    public function handle(PostingWorkflow $workflow): int
    {
        $this->info($workflow->closeExpired().' avis clôturé(s).');

        return self::SUCCESS;
    }
}
