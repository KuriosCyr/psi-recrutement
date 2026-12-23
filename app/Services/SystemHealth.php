<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contrôle de l'installation : ce qui tombe en panne sans rien afficher (e-mails en attente, tâches
 * automatiques arrêtées, configuration de développement en ligne). Montré à l'administrateur et par
 * la commande recrutement:diagnostic.
 */
class SystemHealth
{
    public const HEARTBEAT = 'sante.planificateur';

    private const EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'gd', 'zip', 'intl', 'dom'];

    /** @return array<int, array{label: string, level: 'ok'|'attention'|'erreur', detail: string}> */
    public function checks(): array
    {
        return [$this->environment(), $this->php(), $this->uploads(), $this->database(), $this->storage(), $this->interface(), ...$this->redirection(), $this->mail(), $this->queue(), $this->scheduler(), $this->staff()];
    }

    private function environment(): array
    {
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $local = in_array($host, ['localhost', '127.0.0.1'], true) || preg_match('/\.(local|test|localhost)$/', $host);

        return match (true) {
            ! $local && config('app.debug') => $this->result('Configuration', 'erreur', 'APP_DEBUG=true sur une adresse publique : les erreurs affichent des données internes. Mettez APP_DEBUG=false.'),
            ! $local && app()->environment('local') => $this->result('Configuration', 'erreur', 'APP_ENV=local sur une adresse publique. Mettez APP_ENV=production.'),
            app()->isProduction() && ! str_starts_with((string) config('app.url'), 'https://') => $this->result('Configuration', 'erreur', 'APP_URL n\'est pas en https.'),
            default => $this->result('Configuration', 'ok', 'APP_ENV='.app()->environment().', '.config('app.url')),
        };
    }

    private function php(): array
    {
        $missing = array_filter(self::EXTENSIONS, fn ($e) => ! extension_loaded($e));

        return $missing
            ? $this->result('PHP', 'erreur', 'Extension(s) à activer : '.implode(', ', $missing).'.')
            : $this->result('PHP', 'ok', 'Version '.PHP_VERSION.', extensions présentes.');
    }

    private function uploads(): array
    {
        $needed = (int) Setting::get('taille_max_fichier_mo');
        $limits = collect(['upload_max_filesize', 'post_max_size'])->mapWithKeys(fn ($k) => [$k => ini_parse_quantity((string) ini_get($k))])->filter(fn ($bytes) => $bytes > 0);
        $low = $limits->filter(fn ($bytes) => $bytes < $needed * 1048576)->keys();

        return $low->isEmpty()
            ? $this->result('Envoi de fichiers', 'ok', "Fichiers acceptés jusqu'à {$needed} Mo.")
            : $this->result('Envoi de fichiers', 'erreur', "{$low->implode(' et ')} trop bas dans php.ini : les pièces de {$needed} Mo seront refusées.");
    }

    private function database(): array
    {
        if (DB::getDriverName() !== 'mysql') {
            return $this->result('Base de données', app()->isProduction() ? 'attention' : 'ok', 'Moteur : '.DB::getDriverName().'.');
        }
        $wrong = collect(Schema::getTables(DB::getDatabaseName()))->filter(fn ($t) => strcasecmp((string) $t['engine'], 'InnoDB') !== 0)->count();

        return $wrong
            ? $this->result('Base de données', 'erreur', "{$wrong} table(s) ne sont pas en InnoDB : les liens entre tables et les annulations ne fonctionnent pas. Recréez la base avec « php artisan migrate:fresh » (efface les données) ou convertissez les tables.")
            : $this->result('Base de données', 'ok', 'MySQL, tables InnoDB.');
    }

    private function storage(): array
    {
        $root = storage_path('app/private');
        $target = is_dir($root) ? $root : storage_path('app');
        if (! is_writable($target) || ! is_writable(storage_path('logs')) || ! is_writable(base_path('bootstrap/cache'))) {
            return $this->result('Stockage', 'erreur', 'Dossiers « storage » ou « bootstrap/cache » non accessibles en écriture.');
        }
        $free = (float) @disk_free_space($target) / 1073741824;

        return $this->result('Stockage', $free < 2 ? 'attention' : 'ok', number_format($free, 1, ',', ' ').' Go libres.');
    }

    private function interface(): array
    {
        return is_file(public_path('build/manifest.json')) || is_file(public_path('hot'))
            ? $this->result('Interface', 'ok', 'Compilée.')
            : $this->result('Interface', 'erreur', 'Interface non compilée : lancez « npm run build ».');
    }

    private function mail(): array
    {
        $mailer = (string) config('mail.default');

        return in_array($mailer, ['log', 'array'], true)
            ? $this->result('E-mails', app()->isProduction() ? 'erreur' : 'attention', "MAIL_MAILER={$mailer} : aucun e-mail ne part, ils sont écrits dans storage/logs.")
            : $this->result('E-mails', 'ok', "Envoi par « {$mailer} ». Vérifiez-le avec l'e-mail d'essai (Modèles d'e-mails).");
    }

    /** Ligne affichée seulement si MAIL_ALWAYS_TO est rempli. */
    private function redirection(): array
    {
        $address = config('mail.always_to');

        return match (true) {
            ! $address => [],
            ! filter_var($address, FILTER_VALIDATE_EMAIL) => [$this->result('Redirection des e-mails', 'erreur', "MAIL_ALWAYS_TO={$address} n'est pas une adresse valide : aucun e-mail ne partira.")],
            app()->isProduction() => [$this->result('Redirection des e-mails', 'erreur', "Tous les e-mails partent vers {$address}, aucun ne parvient aux candidats ni au personnel. Videz MAIL_ALWAYS_TO.")],
            default => [$this->result('Redirection des e-mails', 'attention', "Active : tous les e-mails partent vers {$address}, aucun ne parvient aux destinataires réels.")],
        };
    }

    private function queue(): array
    {
        if (config('queue.default') === 'sync') {
            return $this->result('File d\'attente', app()->isProduction() ? 'attention' : 'ok', 'Mode immédiat : les e-mails partent pendant l\'affichage des pages.');
        }
        if (config('queue.default') !== 'database') {
            return $this->result('File d\'attente', 'ok', 'Pilote : '.config('queue.default').'.');
        }
        $oldest = DB::table('jobs')->whereNull('reserved_at')->min('available_at');
        $waiting = DB::table('jobs')->count();
        $minutes = $oldest ? (int) floor(max(0, now()->timestamp - $oldest) / 60) : 0;
        if ($minutes >= 10) {
            return $this->result('File d\'attente', 'erreur', "{$waiting} e-mail(s) bloqué(s), le plus ancien depuis {$minutes} minutes. Lancez « php artisan queue:work ».");
        }
        $failed = DB::table('failed_jobs')->count();

        return $failed
            ? $this->result('File d\'attente', 'attention', "{$failed} envoi(s) en échec. Voir « php artisan queue:failed », puis « php artisan queue:retry all ».")
            : $this->result('File d\'attente', 'ok', $waiting ? "{$waiting} envoi(s) en cours." : 'Rien en attente.');
    }

    private function scheduler(): array
    {
        $last = Cache::get(self::HEARTBEAT);
        $at = $last ? Carbon::createFromTimestamp($last, config('app.timezone')) : null;

        return $at && $at->gt(now()->subMinutes(10))
            ? $this->result('Tâches automatiques', 'ok', 'Dernier passage à '.$at->format('H:i').'.')
            : $this->result('Tâches automatiques', app()->isProduction() ? 'erreur' : 'attention', ($at ? 'Arrêtées depuis le '.$at->format('d/m/Y à H:i') : 'Jamais lancées').' : pas de clôture des avis, de rappels ni d\'anonymisation. Programmez « php artisan schedule:run » chaque minute.');
    }

    /** Un conflit d'intérêts se lève à deux, et le DRH qui évalue ne peut pas valider. */
    private function staff(): array
    {
        $hr = User::query()->where('is_active', true)->whereIn('role', [Role::Rh, Role::Drh])->pluck('role');
        $drh = $hr->filter(fn ($r) => $r === Role::Drh)->count();

        return match (true) {
            $drh === 0 => $this->result('Équipe', 'erreur', 'Aucun compte DRH actif : aucune demande ni aucun rapport ne peut être validé.'),
            $hr->count() < 2 => $this->result('Équipe', 'attention', 'Une seule personne RH/DRH active : personne ne pourra lever son conflit d\'intérêts.'),
            default => $this->result('Équipe', 'ok', "{$hr->count()} comptes RH/DRH actifs, dont {$drh} DRH."),
        };
    }

    private function result(string $label, string $level, string $detail): array
    {
        return compact('label', 'level', 'detail');
    }
}
