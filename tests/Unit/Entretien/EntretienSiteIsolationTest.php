<?php

declare(strict_types=1);

namespace Tests\Unit\Entretien;

use App\Core\Application;
use App\Core\Database;
use App\Core\Http\HttpException;
use App\Modules\Entretien\EntretienService;
use App\Modules\Entretien\RendezVous;
use App\Modules\Users\User;
use App\Shared\Enums\Role;
use App\Shared\Uuid;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Entretien : un utilisateur limité à un site ne voit, ne modifie et ne supprime jamais un rendez-vous d'un autre site
 * (404, comme les demandes) ; liste, planning et rendez-vous liés à une demande sont filtrés.
 *
 * Test d'intégration sur la base locale : données créées dans une transaction annulée à la fin (rien ne reste en base).
 * Ignoré si la base n'est pas joignable.
 */
final class EntretienSiteIsolationTest extends TestCase
{
    private Database $db;
    private EntretienService $service;
    private string $siteA;
    private string $siteB;
    private string $suffix;
    private User $commercialA;
    private User $admin;
    /** @var array<string, string> */
    private array $ids = [];

    protected function setUp(): void
    {
        try {
            $app = Application::boot(dirname(__DIR__, 3));
            $this->db = $app->get(Database::class);
            $this->db->pdo()->beginTransaction();
        } catch (Throwable $exception) {
            self::markTestSkipped('Base de données locale indisponible : ' . $exception->getMessage());
        }

        $this->service = $app->get(EntretienService::class);
        $this->suffix = substr(Uuid::v7(), -8);
        $this->siteA = $this->createSite('iso-atelier-a');
        $this->siteB = $this->createSite('iso-atelier-b');
        $this->commercialA = new User(Uuid::v7(), 'iso@rimco.test', 'Iso', Role::Commercial, [$this->siteA]);
        $this->admin = new User(Uuid::v7(), 'iso-admin@rimco.test', 'Iso admin', Role::SuperAdmin, []);

        // Semaine du lundi 15 juin 2026 : A a deux rendez-vous (un confirmé, une demande), B un confirmé ; A un annulé.
        $this->ids['a-confirme'] = $this->createRdv($this->siteA, 'CONFIRME', '2026-06-16', '2026-06-17 09:00:00');
        $this->ids['a-demande'] = $this->createRdv($this->siteA, 'DEMANDE', '2026-06-18', null);
        $this->ids['a-annule'] = $this->createRdv($this->siteA, 'ANNULE', '2026-06-18', null);
        $this->ids['b-confirme'] = $this->createRdv($this->siteB, 'CONFIRME', '2026-06-16', '2026-06-16 10:00:00');
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->pdo()->inTransaction()) {
            $this->db->pdo()->rollBack();
        }
    }

    #[Test]
    public function laListeNeMontreQueLesRendezVousDesSitesDeLUtilisateur(): void
    {
        $result = $this->service->listForUser($this->commercialA, ['q' => 'Iso' . $this->suffix]);

        self::assertSame(3, $result['pagination']->total);
        self::assertSame([$this->siteA], array_values(array_unique(array_map(static fn(RendezVous $r): string => $r->siteId, $result['items']))));

        $all = $this->service->listForUser($this->admin, ['q' => 'Iso' . $this->suffix]);
        self::assertSame(4, $all['pagination']->total);
    }

    #[Test]
    public function lePlanningEstFiltreParSiteEtSansAnnules(): void
    {
        $week = $this->service->week($this->commercialA, '2026-06-17', new DateTimeImmutable('2026-06-17 08:00'));
        $ids = [];

        foreach ($week['days'] as $day) {
            foreach ($day['items'] as $item) {
                if (str_starts_with($item['rdv']->nom, 'Iso' . $this->suffix)) {
                    $ids[$item['rdv']->id] = $day['date'];
                }
            }
        }

        // Confirmé : rangé au jour du créneau (17), pas au jour souhaité (16) ; annulé absent ; B absent.
        self::assertSame([$this->ids['a-confirme'] => '2026-06-17', $this->ids['a-demande'] => '2026-06-18'], $ids);
        self::assertSame('2026-06-15', $week['monday']->format('Y-m-d'));
        self::assertSame('2026-06-08', $week['previous']);
    }

    #[Test]
    public function unRendezVousDUnAutreSiteRepond404EnLectureEcritureEtSuppression(): void
    {
        $id = $this->ids['b-confirme'];

        $this->assertStatus(404, fn() => $this->service->findForUser($this->commercialA, $id));
        $this->assertStatus(404, fn() => $this->service->update($this->commercialA, $id, ['prenom' => 'X', 'nom' => 'Y', 'telephone' => '0700000000', 'type' => 'AUTRE']));
        $this->assertStatus(404, fn() => $this->service->delete($this->commercialA, $id));
        self::assertSame($id, $this->service->findForUser($this->admin, $id)->id);
    }

    #[Test]
    public function seulLAdministrateurSupprimeEtSeulementUnRendezVousAnnule(): void
    {
        $this->assertStatus(403, fn() => $this->service->delete($this->commercialA, $this->ids['a-annule']));
        $this->assertStatus(409, fn() => $this->service->delete($this->admin, $this->ids['a-confirme']));

        $this->service->delete($this->admin, $this->ids['a-annule']);
        $this->assertStatus(404, fn() => $this->service->findForUser($this->admin, $this->ids['a-annule']));
    }

    #[Test]
    public function uneTransitionInterditeEstRefuseeAvantToutEnregistrement(): void
    {
        $this->assertStatus(409, fn() => $this->service->update($this->commercialA, $this->ids['a-demande'], [
            'prenom' => 'Iso', 'nom' => 'Iso' . $this->suffix, 'telephone' => '0700000000', 'type' => 'REVISION', 'transition' => 'TERMINE',
        ]));
    }

    private function assertStatus(int $status, callable $call): void
    {
        try {
            $call();
            self::fail('Erreur ' . $status . ' attendue.');
        } catch (HttpException $exception) {
            self::assertSame($status, $exception->status);
        }
    }

    private function createSite(string $code): string
    {
        $id = Uuid::v7();
        $code = $code . '-' . $this->suffix;
        $this->db->execute(
            'INSERT INTO sites (id, code, nom, domaine, api_key_hash, actif) VALUES (?, ?, ?, ?, ?, 1)',
            [$id, $code, 'Site ' . $code, $code . '.test', hash('sha256', $id)],
        );

        return $id;
    }

    private function createRdv(string $siteId, string $statut, string $dateSouhaitee, ?string $debut): string
    {
        $id = Uuid::v7();
        $this->db->execute(
            'INSERT INTO rendez_vous (id, site_id, statut, type_intervention, prenom, nom, telephone, date_souhaitee, debut_confirme, duree_minutes, consentement_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $siteId, $statut, 'REVISION', 'Iso', 'Iso' . $this->suffix . '-' . $statut, '0700000000', $dateSouhaitee, $debut, $debut === null ? null : 60, '2026-06-01 00:00:00'],
        );

        return $id;
    }
}
