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
        $admin = $this->user(Role::Admin, []);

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
    public function leResponsableTravailleSurSesSitesSansSupprimer(): void
    {
        $manager = $this->user(Role::Manager, [self::KIA]);

        self::assertTrue(EntretienAccess::canEdit($manager, self::KIA));
        self::assertFalse(EntretienAccess::canView($manager, self::GW));
        self::assertFalse(EntretienAccess::canEdit($manager, self::GW));
        self::assertFalse(EntretienAccess::canDelete($manager, self::KIA, StatutRendezVous::Annule));
        self::assertFalse(EntretienAccess::canCreate($this->user(Role::Manager, [])));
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
