<?php

declare(strict_types=1);

namespace Tests\Unit\Auth;

use App\Shared\Auth\Policy;
use App\Shared\Enums\Permission;
use App\Shared\Enums\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Matrice des droits, case par case : toute modification de Policy doit modifier ce tableau (revue explicite).
 */
final class PolicyTest extends TestCase
{
    /**
     * Rôles autorisés pour chaque permission. Tout rôle absent de la liste est refusé.
     *
     * @var array<string, list<Role>>
     */
    private const array EXPECTED = [
        'leads.read_all' => [Role::SuperAdmin],
        'leads.read_assigned' => [Role::Commercial],
        'leads.update' => [Role::SuperAdmin, Role::Commercial],
        'leads.read_aggregate' => [Role::SuperAdmin, Role::DirectionMarketing, Role::Marketeer],
        'leads.assign' => [Role::SuperAdmin],
        'leads.export' => [Role::SuperAdmin],
        'catalogue.edit' => [Role::SuperAdmin, Role::DirectionMarketing, Role::Marketeer],
        'brands.manage' => [Role::SuperAdmin],
        'content.edit' => [Role::SuperAdmin, Role::DirectionMarketing, Role::Marketeer],
        'media.manage' => [Role::SuperAdmin, Role::DirectionMarketing, Role::Marketeer],
        'media.share_global' => [Role::SuperAdmin],
        'entretien.manage' => [Role::SuperAdmin, Role::Commercial],
        'entretien.delete' => [Role::SuperAdmin],
        'users.manage' => [Role::SuperAdmin],
        'audit.read' => [Role::SuperAdmin],
        'api_docs.read' => [Role::SuperAdmin],
    ];

    /**
     * @return iterable<string, array{Role, Permission, bool}>
     */
    public static function matrix(): iterable
    {
        foreach (Permission::cases() as $permission) {
            foreach (Role::cases() as $role) {
                yield $role->value . ' / ' . $permission->value => [
                    $role,
                    $permission,
                    in_array($role, self::EXPECTED[$permission->value], true),
                ];
            }
        }
    }

    #[Test]
    #[DataProvider('matrix')]
    public function chaqueCaseDeLaMatriceEstAttendue(Role $role, Permission $permission, bool $expected): void
    {
        self::assertSame($expected, Policy::allows($role, $permission));
    }

    #[Test]
    public function chaquePermissionEstCouverteParLeTableau(): void
    {
        foreach (Permission::cases() as $permission) {
            self::assertArrayHasKey($permission->value, self::EXPECTED, 'Permission ajoutée sans test : ' . $permission->value);
        }
    }

    #[Test]
    public function lesRolesMarketingNAccedentJamaisAuxCoordonneesNiAuxReglages(): void
    {
        foreach ([Role::DirectionMarketing, Role::Marketeer] as $role) {
            self::assertFalse($role->canReadLeads(), $role->value);
            self::assertFalse($role->allows(Permission::UsersManage), $role->value);
            self::assertFalse($role->allows(Permission::AuditRead), $role->value);
            self::assertFalse($role->allows(Permission::EntretienManage), $role->value);
            self::assertFalse($role->seesAllSites(), $role->value);
        }
    }

    #[Test]
    public function seulLeSuperAdminVoitTousLesSitesEtDoitAvoirLaDoubleAuthentification(): void
    {
        foreach (Role::cases() as $role) {
            self::assertSame($role === Role::SuperAdmin, $role->seesAllSites(), $role->value);
            self::assertSame($role === Role::SuperAdmin, $role->requiresMfa(), $role->value);
        }
    }
}
