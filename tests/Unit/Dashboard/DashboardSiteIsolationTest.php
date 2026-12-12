<?php

declare(strict_types=1);

namespace Tests\Unit\Dashboard;

use App\Core\Application;
use App\Core\Database;
use App\Modules\Dashboard\DashboardService;
use App\Modules\Users\User;
use App\Shared\Enums\Role;
use App\Shared\Uuid;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Isolation par site : un utilisateur limité à un site ne voit jamais les chiffres des autres sites.
 *
 * Test d'intégration sur la base locale : toutes les données sont créées dans une transaction annulée à la fin
 * (rien ne reste en base). Ignoré si la base n'est pas joignable.
 */
final class DashboardSiteIsolationTest extends TestCase
{
    private Database $db;
    private DashboardService $service;
    private string $siteA;
    private string $siteB;

    protected function setUp(): void
    {
        try {
            $app = Application::boot(dirname(__DIR__, 3));
            $this->db = $app->get(Database::class);
            $this->db->pdo()->beginTransaction();
        } catch (Throwable $exception) {
            self::markTestSkipped('Base de données locale indisponible : ' . $exception->getMessage());
        }

        $this->service = $app->get(DashboardService::class);
        $this->siteA = $this->createSite('iso-a');
        $this->siteB = $this->createSite('iso-b');

        // Site A : 3 demandes (2 nouvelles, 1 gagnée). Site B : 4 demandes (3 nouvelles, 1 perdue).
        // Dates souhaitées : une par site, le même jour (aujourd'hui).
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $this->createLead($this->siteA, 'NOUVEAU', 'Alpha', $today);
        $this->createLead($this->siteA, 'NOUVEAU', 'Alpha', null);
        $this->createLead($this->siteA, 'GAGNE', 'Alpha', null);
        $this->createLead($this->siteB, 'NOUVEAU', 'Bravo', $today);
        $this->createLead($this->siteB, 'NOUVEAU', 'Bravo', null);
        $this->createLead($this->siteB, 'NOUVEAU', 'Bravo', null);
        $this->createLead($this->siteB, 'PERDU', 'Bravo', null);
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->pdo()->inTransaction()) {
            $this->db->pdo()->rollBack();
        }
    }

    private function createSite(string $code): string
    {
        $id = Uuid::v7();
        $this->db->execute(
            'INSERT INTO sites (id, code, nom, domaine, api_key_hash, actif) VALUES (?, ?, ?, ?, ?, 1)',
            [$id, $code . '-' . substr($id, -6), 'Site ' . $code, $code . '.test', hash('sha256', $id)],
        );

        return $id;
    }

    private function createLead(string $siteId, string $statut, string $nom, ?string $dateSouhaitee): void
    {
        $this->db->execute(
            "INSERT INTO leads (id, site_id, type, statut, prenom, nom, telephone, date_souhaitee, consentement_at)
             VALUES (?, ?, 'ESSAI', ?, 'Test', ?, '0102030405', ?, NOW())",
            [Uuid::v7(), $siteId, $statut, $nom, $dateSouhaitee],
        );
    }

    /**
     * @param list<string> $siteIds
     */
    private function user(Role $role, array $siteIds): User
    {
        return new User(Uuid::v7(), 'iso@example.test', 'Iso Lation', $role, $siteIds);
    }

    #[Test]
    public function aUserLimitedToOneSiteOnlySeesThatSite(): void
    {
        $data = $this->service->build($this->user(Role::Commercial, [$this->siteA]), null);

        self::assertSame(3, $data->total);
        self::assertSame(2, $data->nouveau);
        self::assertSame(1, $data->gagne);
        self::assertSame(1, $data->siteCount);
        self::assertSame('Site iso-a', $data->sites[0]['nom']);
        self::assertSame(3, $data->sites[0]['total']);
        self::assertSame(33.3, $data->conversion);

        // « À traiter » : uniquement les demandes du site A.
        self::assertCount(2, $data->recentNew);

        foreach ($data->recentNew as $lead) {
            self::assertSame($this->siteA, $lead->siteId);
        }

        // Calendrier : seule la demande du site A apparaît (le site B a aussi une date aujourd'hui).
        self::assertSame(1, $data->calendarCount);
        $leads = array_merge(...array_map(static fn(array $day): array => $day['leads'], $data->calendar));
        self::assertSame($this->siteA, $leads[0]->siteId);
    }

    #[Test]
    public function aUserWithoutAnySiteSeesNothing(): void
    {
        $data = $this->service->build($this->user(Role::Commercial, []), null);

        self::assertSame(0, $data->total);
        self::assertSame(0, $data->nouveau);
        self::assertSame(0, $data->siteCount);
        self::assertSame([], $data->recentNew);
        self::assertSame(0, $data->calendarCount);
        self::assertSame(0.0, $data->conversion);
    }

    #[Test]
    public function anAdminSeesEverySite(): void
    {
        $data = $this->service->build($this->user(Role::SuperAdmin, []), null);

        self::assertGreaterThanOrEqual(7, $data->total);
        self::assertGreaterThanOrEqual(5, $data->nouveau);
        self::assertGreaterThanOrEqual(2, $data->siteCount);
    }

    #[Test]
    public function twoSitesAddUpForAUserWhoSeesBoth(): void
    {
        $data = $this->service->build($this->user(Role::Commercial, [$this->siteA, $this->siteB]), null);

        self::assertSame(7, $data->total);
        self::assertSame(5, $data->nouveau);
        self::assertSame(2, $data->siteCount);
        self::assertSame(2, $data->calendarCount);
        self::assertTrue($data->showLeadDetails);
    }

    #[Test]
    public function marketingRolesSeeTotalsButNoProspectNames(): void
    {
        foreach ([Role::Marketeer, Role::DirectionMarketing] as $role) {
            $data = $this->service->build($this->user($role, [$this->siteA, $this->siteB]), null);

            self::assertSame(7, $data->total, $role->value);
            self::assertSame(5, $data->nouveau, $role->value);
            self::assertFalse($data->showLeadDetails, $role->value);
            self::assertSame([], $data->recentNew, $role->value);
            self::assertSame(0, $data->calendarCount, $role->value);

            foreach ($data->calendar as $day) {
                self::assertSame([], $day['leads'], $role->value);
            }
        }
    }
}
