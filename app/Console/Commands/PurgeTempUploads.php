<?php

namespace App\Console\Commands;

use App\Services\DocumentService;
use Illuminate\Console\Command;

class PurgeTempUploads extends Command
{
    protected $signature = 'recrutement:purger-televersements';

    protected $description = 'Supprime les fichiers provisoires de plus de 48 heures (formulaires jamais envoyés)';

    public function handle(DocumentService $documents): int
    {
        $this->info($documents->purgeTemporary().' fichier(s) provisoire(s) supprimé(s).');

        return self::SUCCESS;
    }
}
