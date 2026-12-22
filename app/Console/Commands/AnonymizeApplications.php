<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Anonymizer;
use Illuminate\Console\Command;

class AnonymizeApplications extends Command
{
    protected $signature = 'recrutement:anonymiser';

    protected $description = 'Anonymise les candidatures non retenues dont la durée de conservation est dépassée';

    public function handle(Anonymizer $anonymizer): int
    {
        $this->info($anonymizer->anonymizeExpired().' dossier(s) anonymisé(s) (conservation : '.Setting::get('duree_conservation_mois').' mois).');

        return self::SUCCESS;
    }
}
