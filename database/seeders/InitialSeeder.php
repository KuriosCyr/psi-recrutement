<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;
use App\Support\EmailTemplates;
use Database\Seeders\Support\Benin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Mise en service réelle (sans données de démonstration) :
 * modèles d'e-mails, départements de départ et premier compte administrateur.
 */
class InitialSeeder extends Seeder
{
    public function run(): void
    {
        EmailTemplates::sync();

        if (Department::query()->doesntExist()) {
            foreach (Benin::DEPARTEMENTS as $name) {
                Department::query()->create(['name' => $name]);
            }
        }

        if (User::query()->doesntExist()) {
            $email = env('ADMIN_EMAIL') ?: $this->command->ask('Adresse e-mail du premier administrateur');
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Adresse e-mail du premier administrateur manquante ou invalide. Renseignez ADMIN_EMAIL, puis relancez.');
            }
            $password = Str::password(16);
            User::query()->create(['name' => 'Administrateur', 'email' => mb_strtolower($email), 'password' => $password, 'role' => Role::Admin, 'email_verified_at' => now(), 'is_active' => true]);
            $this->command->warn("Compte administrateur créé : {$email}");
            $this->command->warn("Mot de passe provisoire (à changer tout de suite) : {$password}");
        }
    }
}
