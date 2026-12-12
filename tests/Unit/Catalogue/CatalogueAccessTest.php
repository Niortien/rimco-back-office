<?php

declare(strict_types=1);

namespace Tests\Unit\Catalogue;

use App\Modules\Catalogue\CatalogueAccess;
use App\Modules\Catalogue\Marque;
use App\Modules\Users\User;
use App\Shared\Enums\Role;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Droits sur le catalogue : ADMIN tout ; MANAGER modèles et versions des marques de ses sites ;
 * COMMERCIAL lecture seule ; marque d'un autre site = hors périmètre.
 */
final class CatalogueAccessTest extends TestCase
{
    private const string SITE_KIA = 'site-kia';
    private const string SITE_GW = 'site-greatwall';
    private const string SITE_GROUPE = 'site-rimco';

    #[Test]
    public function lAdministrateurPeutToutFaireMemeSurUneMarqueSansSite(): void
    {
        $admin = $this->user(Role::SuperAdmin, []);
        $orpheline = $this->marque([]);

        self::assertTrue(CatalogueAccess::canView($admin, $orpheline));
        self::assertTrue(CatalogueAccess::canEditModeles($admin, $orpheline));
        self::assertTrue(CatalogueAccess::canManageMarques($admin));
    }

    #[Test]
    public function leResponsableModifieLesModelesDesMarquesDeSesSitesSeulement(): void
    {
        $manager = $this->user(Role::Marketeer, [self::SITE_KIA]);

        self::assertTrue(CatalogueAccess::canEditModeles($manager, $this->marque([self::SITE_KIA, self::SITE_GROUPE])));
        self::assertFalse(CatalogueAccess::canView($manager, $this->marque([self::SITE_GW])));
        self::assertFalse(CatalogueAccess::canEditModeles($manager, $this->marque([self::SITE_GW])));
        self::assertFalse(CatalogueAccess::canManageMarques($manager), 'Seul l\'administrateur gère les marques.');
    }

    #[Test]
    public function leCommercialConsulteSansRienModifier(): void
    {
        $commercial = $this->user(Role::Commercial, [self::SITE_KIA]);
        $kia = $this->marque([self::SITE_KIA]);

        self::assertTrue(CatalogueAccess::canView($commercial, $kia));
        self::assertFalse(CatalogueAccess::canEditModeles($commercial, $kia));
        self::assertFalse(CatalogueAccess::canManageMarques($commercial));
        self::assertFalse(CatalogueAccess::canView($commercial, $this->marque([self::SITE_GW])));
        self::assertFalse(Role::Commercial->canEditCatalogue());
    }

    #[Test]
    public function unUtilisateurSansSiteNeVoitAucuneMarque(): void
    {
        self::assertFalse(CatalogueAccess::canView($this->user(Role::Marketeer, []), $this->marque([self::SITE_KIA])));
        self::assertFalse(CatalogueAccess::canView($this->user(Role::Marketeer, [self::SITE_KIA]), $this->marque([])));
    }

    #[Test]
    public function lesImagesAutoriseesViennentDesSitesDeLaMarqueEtDeLUtilisateur(): void
    {
        $marque = $this->marque([self::SITE_KIA, self::SITE_GROUPE]);

        self::assertSame([self::SITE_KIA, self::SITE_GROUPE], CatalogueAccess::imageSiteIds($this->user(Role::SuperAdmin, []), $marque));
        self::assertSame([self::SITE_KIA], CatalogueAccess::imageSiteIds($this->user(Role::Marketeer, [self::SITE_KIA, self::SITE_GW]), $marque));
    }

    /**
     * @param list<string> $siteIds
     */
    private function user(Role $role, array $siteIds): User
    {
        return new User('u', 'u@rimco.test', 'Utilisateur', $role, $siteIds);
    }

    /**
     * @param list<string> $siteIds
     */
    private function marque(array $siteIds): Marque
    {
        return new Marque('m', 'kia', 'Kia', null, null, 0, true, $siteIds);
    }
}
