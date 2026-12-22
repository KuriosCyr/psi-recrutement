<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Par défaut : jeu de démonstration complet (données fictives).
     * En production, utilisez plutôt : php artisan db:seed --class=InitialSeeder
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
