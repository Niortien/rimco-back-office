<?php

declare(strict_types=1);

namespace Tests\Unit\Entretien;

use App\Modules\Entretien\EntretienAccess;
use App\Modules\Users\User;
use App\Shared\Enums\Role;
use App\Shared\Enums\StatutRendezVous;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EntretienAccessTest extends TestCase
{
    private const string KIA = 'site-kia';
    private const string GW = 'site-gw';

    #[Test]
    public function lAdministrateurFaitToutEtSupprimeSeulementUnRendezVousAnnule(): void
    {
        $admin = $this->user(Role::SuperAdmin, []);

        self::assertTrue(EntretienAccess::canEdit($admin, self::GW));
        self::assertTrue(EntretienAccess::canCreate($admin));
        self::assertTrue(EntretienAccess::canDelete($admin, self::GW, StatutRendezVous::Annule));

        foreach (StatutRendezVous::cases() as $statut) {
            if ($statut !== StatutRendezVous::Annule) {
                self::assertFalse(EntretienAccess::canDelete($admin, self::GW, $statut), $statut->value);
            }
        }
    }

    #[Test]
    public function lesRolesMarketingNOntPasAccesALAtelier(): void
    {
        // Les rendez-vous contiennent les coordonnées des clients : aucun accès, même sur leurs propres sites.
        foreach ([Role::Marketeer, Role::DirectionMarketing] as $role) {
            $user = $this->user($role, [self::KIA]);

            self::assertFalse(EntretienAccess::canView($user, self::KIA), $role->value);
            self::assertFalse(EntretienAccess::canEdit($user, self::KIA), $role->value);
            self::assertFalse(EntretienAccess::canCreate($user), $role->value);
            self::assertFalse(EntretienAccess::canDelete($user, self::KIA, StatutRendezVous::Annule), $role->value);
        }
    }

    #[Test]
    public function leCommercialGereLAtelierDeSesSitesMaisNeSupprimeRien(): void
    {
        $commercial = $this->user(Role::Commercial, [self::KIA]);

        self::assertTrue(Role::Commercial->canManageEntretien());
        self::assertFalse(Role::Commercial->canDeleteRendezVous());
        self::assertTrue(EntretienAccess::canCreate($commercial));
        self::assertTrue(EntretienAccess::canEdit($commercial, self::KIA));
        self::assertFalse(EntretienAccess::canView($commercial, self::GW));
        self::assertFalse(EntretienAccess::canDelete($commercial, self::KIA, StatutRendezVous::Annule));
    }

    /**
     * @param list<string> $siteIds
     */
    private function user(Role $role, array $siteIds): User
    {
        return new User('u-' . $role->value, $role->value . '@rimco.test', 'Test', $role, $siteIds);
    }
}
