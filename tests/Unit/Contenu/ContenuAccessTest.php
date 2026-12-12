<?php

declare(strict_types=1);

namespace Tests\Unit\Contenu;

use App\Modules\Contenu\ContenuAccess;
use App\Modules\Users\User;
use App\Shared\Enums\Role;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContenuAccessTest extends TestCase
{
    private const string KIA = 'site-kia';
    private const string GW = 'site-gw';

    #[Test]
    public function lAdministrateurVoitEtModifieTout(): void
    {
        $admin = $this->user(Role::SuperAdmin, []);

        self::assertTrue(ContenuAccess::canView($admin, self::GW));
        self::assertTrue(ContenuAccess::canEdit($admin, self::GW));
        self::assertTrue(ContenuAccess::canCreate($admin));
    }

    #[Test]
    public function leResponsableModifieSeulementSesSites(): void
    {
        $manager = $this->user(Role::Marketeer, [self::KIA]);

        self::assertTrue(ContenuAccess::canEdit($manager, self::KIA));
        self::assertFalse(ContenuAccess::canView($manager, self::GW));
        self::assertFalse(ContenuAccess::canEdit($manager, self::GW));
        self::assertTrue(ContenuAccess::canCreate($manager));
        // Responsable sans site : ne peut rien créer
        self::assertFalse(ContenuAccess::canCreate($this->user(Role::Marketeer, [])));
    }

    #[Test]
    public function leCommercialConsulteSansModifier(): void
    {
        $commercial = $this->user(Role::Commercial, [self::KIA]);

        self::assertTrue(ContenuAccess::canView($commercial, self::KIA));
        self::assertFalse(ContenuAccess::canEdit($commercial, self::KIA));
        self::assertFalse(ContenuAccess::canCreate($commercial));
        self::assertFalse(ContenuAccess::canView($commercial, self::GW));
        self::assertFalse(Role::Commercial->canEditContenu());
        self::assertTrue(Role::Marketeer->canEditContenu());
    }

    #[Test]
    public function uneImageDoitEtrePartageeOuDuMemeSite(): void
    {
        self::assertTrue(ContenuAccess::imageAllowed(null, self::KIA));
        self::assertTrue(ContenuAccess::imageAllowed(self::KIA, self::KIA));
        self::assertFalse(ContenuAccess::imageAllowed(self::GW, self::KIA));
    }

    /**
     * @param list<string> $siteIds
     */
    private function user(Role $role, array $siteIds): User
    {
        return new User('u', 'u@rimco.test', 'Utilisateur', $role, $siteIds);
    }
}
