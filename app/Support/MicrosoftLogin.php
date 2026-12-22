<?php

namespace App\Support;

/**
 * Connexion Microsoft : ouverte seulement si l'annuaire de PSI est désigné. Avec « common », « organizations » ou
 * « consumers », Microsoft authentifierait n'importe quelle organisation ou n'importe quel compte personnel.
 */
class MicrosoftLogin
{
    private const SHARED_TENANTS = ['', 'common', 'organizations', 'consumers'];

    public static function enabled(): bool
    {
        return filled(config('services.microsoft.client_id'))
            && ! in_array(mb_strtolower(trim((string) config('services.microsoft.tenant'))), self::SHARED_TENANTS, true);
    }
}
