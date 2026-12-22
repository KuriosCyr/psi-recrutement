<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Paramètres généraux de la plateforme (clé → valeur). */
class Setting extends Model
{
    public const DEFAULTS = [
        'poids_preselection' => 30,
        'poids_epreuves' => 70,
        'seuil_preselection' => 60,
        'seuil_ecart' => 30,
        'duree_conservation_mois' => 24,
        'taille_max_fichier_mo' => 5,
        'delai_relance_jours' => 3,
        'version_consentement' => '2026-01',
    ];

    public const LABELS = [
        'poids_preselection' => 'Poids de la présélection dans la note finale (%)',
        'poids_epreuves' => 'Poids des épreuves dans la note finale (%)',
        'seuil_preselection' => 'Seuil de présélection automatique (/100)',
        'seuil_ecart' => 'Écart entre évaluateurs à signaler (% du barème)',
        'duree_conservation_mois' => 'Durée de conservation des dossiers non retenus (mois)',
        'taille_max_fichier_mo' => 'Taille maximale d\'un fichier (Mo)',
        'delai_relance_jours' => 'Délai avant relance d\'un évaluateur (jours)',
        'version_consentement' => 'Version du texte de consentement',
    ];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var array<string, mixed>|null */
    protected static ?array $cache = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        self::$cache ??= self::query()->pluck('value', 'key')->all();

        return self::$cache[$key] ?? self::DEFAULTS[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
        self::flush();
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
