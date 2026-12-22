<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Par défaut : jeu de démonstration complet (données fictives).
     * En production (APP_ENV=production) : mise en service réelle, jamais la démonstration.
     */
    public function run(): void
    {
        $this->call(app()->isProduction() ? InitialSeeder::class : DemoSeeder::class);
    }
}
