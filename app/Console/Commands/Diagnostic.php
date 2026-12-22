<?php

namespace App\Console\Commands;

use App\Services\SystemHealth;
use Illuminate\Console\Command;

class Diagnostic extends Command
{
    protected $signature = 'recrutement:diagnostic';

    protected $description = 'Contrôle l\'installation : PHP, base, e-mails, file d\'attente, tâches automatiques';

    public function handle(SystemHealth $health): int
    {
        $checks = collect($health->checks());
        $marks = ['ok' => '<info>OK</info>', 'attention' => '<comment>À VOIR</comment>', 'erreur' => '<error>ERREUR</error>'];
        $this->table(['Contrôle', 'État', 'Détail'], $checks->map(fn ($c) => [$c['label'], $marks[$c['level']], wordwrap($c['detail'], 90)]));
        $this->line('Les limites de php.ini affichées ici sont celles de la ligne de commande ('.php_ini_loaded_file().'). Celles du site sont sur le tableau de bord de l\'administrateur.');

        return $checks->contains('level', 'erreur') ? self::FAILURE : self::SUCCESS;
    }
}
