<?php

declare(strict_types=1);

namespace App\Shared\Auth;

use App\Shared\Enums\Permission;
use App\Shared\Enums\Role;

/**
 * Matrice des droits : quelles permissions a chaque rôle. Aucun privilège implicite :
 * une permission absente de la liste d'un rôle est refusée, y compris pour le Super Admin.
 *
 * Les droits sont dans le code (et non en base) : versionnés, relus en revue de code, testés un par un
 * (tests/Unit/Auth/PolicyTest.php).
 */
final class Policy
{
    /** @var array<string, list<Permission>>|null */
    private static ?array $matrix = null;

    public static function allows(Role $role, Permission $permission): bool
    {
        return in_array($permission, self::permissionsOf($role), true);
    }

    /**
     * @return list<Permission>
     */
    public static function permissionsOf(Role $role): array
    {
        return self::matrix()[$role->value];
    }

    /**
     * @return array<string, list<Permission>>
     */
    private static function matrix(): array
    {
        return self::$matrix ??= [
            // Plateforme, accès, intégrations, sécurité. Voit aussi les demandes pour superviser.
            Role::SuperAdmin->value => [
                Permission::LeadsReadAll,
                Permission::LeadsUpdate,
                Permission::LeadsReadAggregate,
                Permission::LeadsAssign,
                Permission::LeadsExport,
                Permission::CatalogueEdit,
                Permission::BrandsManage,
                Permission::ContentEdit,
                Permission::MediaManage,
                Permission::MediaShareGlobal,
                Permission::EntretienManage,
                Permission::EntretienDelete,
                Permission::UsersManage,
                Permission::AuditRead,
                Permission::ApiDocsRead,
            ],
            // Pilotage : chiffres agrégés, contenus, catalogue. Pas de coordonnées de prospects, pas de réglages techniques.
            Role::DirectionMarketing->value => [
                Permission::LeadsReadAggregate,
                Permission::CatalogueEdit,
                Permission::ContentEdit,
                Permission::MediaManage,
            ],
            // Contenus et médias de ses sites, résultats agrégés. Pas de coordonnées de prospects.
            Role::Marketeer->value => [
                Permission::LeadsReadAggregate,
                Permission::CatalogueEdit,
                Permission::ContentEdit,
                Permission::MediaManage,
            ],
            // Traitement des demandes et de l'atelier. Pas de contenus, pas de réglages.
            Role::Commercial->value => [
                Permission::LeadsReadAssigned,
                Permission::LeadsUpdate,
                Permission::EntretienManage,
            ],
        ];
    }
}
