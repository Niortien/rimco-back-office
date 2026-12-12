<?php

declare(strict_types=1);

namespace Tests\Unit\Leads;

use App\Core\Application;
use App\Core\Database;
use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Modules\Leads\AssignmentRepository;
use App\Modules\Leads\AssignmentService;
use App\Modules\Leads\LeadCsv;
use App\Modules\Leads\LeadService;
use App\Modules\Leads\ModeAttribution;
use App\Modules\Leads\StatutEssai;
use App\Modules\Leads\Telephone;
use App\Modules\Sites\Site;
use App\Modules\Users\User;
use App\Shared\Enums\Role;
use App\Shared\Enums\StatutLead;
use App\Shared\Uuid;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Lot 2 : périmètre du commercial, transitions, doublons, double envoi, attribution, essais, export.
 *
 * Test d'intégration sur la base locale, dans une transaction annulée à la fin (rien ne reste en base).
 */
final class LeadWorkflowTest extends TestCase
{
    private Database $db;
    private LeadService $leads;
    private AssignmentService $assignment;
    private Site $site;
    private User $admin;
    private User $alice;
    private User $bob;

    protected function setUp(): void
    {
        try {
            $app = Application::boot(dirname(__DIR__, 3));
            $this->db = $app->get(Database::class);
            $this->db->pdo()->beginTransaction();
        } catch (Throwable $exception) {
            self::markTestSkipped('Base de données locale indisponible : ' . $exception->getMessage());
        }

        $this->leads = $app->get(LeadService::class);
        $this->assignment = $app->get(AssignmentService::class);
        $siteId = Uuid::v7();
        $code = 'lot2-' . substr($siteId, -6);
        $this->db->execute(
            'INSERT INTO sites (id, code, nom, domaine, api_key_hash, actif) VALUES (?, ?, ?, ?, ?, 1)',
            [$siteId, $code, 'Site lot 2', $code . '.test', hash('sha256', $siteId)],
        );
        $this->site = new Site($siteId, $code, 'Site lot 2', $code . '.test', true);
        $this->admin = $this->createUser(Role::SuperAdmin, []);
        $this->alice = $this->createUser(Role::Commercial, [$siteId]);
        $this->bob = $this->createUser(Role::Commercial, [$siteId]);
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->pdo()->inTransaction()) {
            $this->db->pdo()->rollBack();
        }
    }

    #[Test]
    public function unCommercialNeVoitQueSesDemandes(): void
    {
        $mine = $this->submit(['telephone' => '0701010101']);
        $other = $this->submit(['telephone' => '0702020202']);
        $this->leads->assign($this->admin, $mine, ['commercial' => $this->alice->id]);
        $this->leads->assign($this->admin, $other, ['commercial' => $this->bob->id]);

        $ids = array_map(static fn($lead): string => $lead->id, $this->leads->listForUser($this->alice, [])['items']);
        self::assertSame([$mine], $ids);
        self::assertSame($mine, $this->leads->findForUser($this->alice, $mine)->id);

        // La demande d'un collègue n'existe pas pour lui (404, pas 403), même en écriture.
        $this->expectStatus(404, fn() => $this->leads->findForUser($this->alice, $other));
        $this->expectStatus(404, fn() => $this->leads->changeStatut($this->alice, $other, ['statut' => 'CONTACTE']));

        // Le Super Admin voit tout ; un commercial ne peut pas attribuer.
        self::assertCount(2, $this->leads->listForUser($this->admin, [])['items']);
        $this->expectStatus(403, fn() => $this->leads->assign($this->alice, $mine, ['commercial' => $this->alice->id]));
    }

    #[Test]
    public function lAttributionPasseEnAttribueEtNotifieSansCoordonnees(): void
    {
        $id = $this->submit(['prenom' => 'Awa', 'nom' => 'Konan']);
        $lead = $this->leads->assign($this->admin, $id, ['commercial' => $this->alice->id]);

        self::assertSame(StatutLead::Attribue, $lead->statut);
        $titre = (string) $this->db->fetchValue('SELECT titre FROM notifications WHERE user_id = ?', [$this->alice->id]);
        self::assertStringNotContainsString('Konan', $titre);
        self::assertStringNotContainsString('0707', $titre);

        // Un commercial qui n'est pas rattaché au site est refusé.
        $outsider = $this->createUser(Role::Commercial, []);
        $this->expectValidation(fn() => $this->leads->assign($this->admin, $id, ['commercial' => $outsider->id]));
    }

    #[Test]
    public function lesTransitionsSontVerifieesEtLaPerteExigeUnMotif(): void
    {
        $id = $this->submit();

        $this->expectStatus(409, fn() => $this->leads->changeStatut($this->admin, $id, ['statut' => 'CONVERTI']));
        $this->expectValidation(fn() => $this->leads->changeStatut($this->admin, $id, ['statut' => 'PERDU']));
        $this->expectValidation(fn() => $this->leads->changeStatut($this->admin, $id, ['statut' => 'PERDU', 'motif' => 'NON_RENSEIGNE']));

        $lead = $this->leads->changeStatut($this->admin, $id, ['statut' => 'PERDU', 'motif' => 'PRIX']);
        self::assertSame(StatutLead::Perdu, $lead->statut);
        self::assertSame('PRIX', $lead->motifPerte?->value);

        // Réouverture : le motif est effacé.
        self::assertNull($this->leads->changeStatut($this->admin, $id, ['statut' => 'CONTACTE'])->motifPerte);
    }

    #[Test]
    public function unDoubleEnvoiNeCreePasDeuxiemeDemande(): void
    {
        $first = $this->submit(['telephone' => '07 03 03 03 03', 'message' => 'Bonjour']);
        $second = $this->submit(['telephone' => '0703030303', 'message' => 'Bonjour']);

        self::assertSame($first, $second);
        self::assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM leads WHERE site_id = ?', [$this->site->id]));
    }

    #[Test]
    public function leMemeNumeroSous30JoursEstSignaleSansEtreBloque(): void
    {
        $first = $this->submit(['telephone' => '0704040404', 'message' => 'Premier']);
        $second = $this->submit(['telephone' => '+225 07 04 04 04 04', 'type' => 'DEVIS', 'message' => 'Autre']);

        self::assertNotSame($first, $second);
        self::assertSame($first, $this->leads->findForUser($this->admin, $second)->doublonDe);
        self::assertNull($this->leads->findForUser($this->admin, $first)->doublonDe);
    }

    #[Test]
    public function unEssaiArriveAConfirmerEtNeSeConfirmeQueParUnUtilisateur(): void
    {
        $id = $this->submit(['type' => 'ESSAI', 'dateSouhaitee' => date('Y-m-d', strtotime('+3 days'))]);
        $lead = $this->leads->findForUser($this->admin, $id);
        $essai = $this->leads->testDriveFor($lead);

        self::assertNotNull($essai);
        self::assertSame(StatutEssai::AConfirmer, $essai->statut);
        self::assertNull($essai->confirmePar);

        // Confirmer exige une date ; réaliser directement est refusé.
        $this->expectValidation(fn() => $this->leads->updateTestDrive($this->admin, $id, ['statut' => 'CONFIRME']));
        $this->expectStatus(409, fn() => $this->leads->updateTestDrive($this->admin, $id, ['statut' => 'REALISE']));

        // Une demande pas encore contactée ne passe pas « Essai planifié » d'elle-même (transition non permise).
        $this->leads->changeStatut($this->admin, $id, ['statut' => 'CONTACTE']);
        $confirmed = $this->leads->updateTestDrive($this->admin, $id, ['statut' => 'CONFIRME', 'datePrevue' => date('Y-m-d', strtotime('+3 days')) . ' 10:00']);

        self::assertSame(StatutEssai::Confirme, $confirmed->statut);
        self::assertSame($this->admin->nom, $confirmed->confirmePar);
        self::assertSame(StatutLead::EssaiPlanifie, $this->leads->findForUser($this->admin, $id)->statut);
    }

    #[Test]
    public function leTourniquetDistribueChacunSonTour(): void
    {
        $this->assignment->create($this->admin, ['site' => $this->site->id, 'mode' => ModeAttribution::Tourniquet->value]);

        $owners = [];

        foreach (['0705050501', '0705050502', '0705050503', '0705050504'] as $tel) {
            $owners[] = $this->leads->findForUser($this->admin, $this->submit(['telephone' => $tel]))->assigneId;
        }

        self::assertSame($owners[0], $owners[2]);
        self::assertSame($owners[1], $owners[3]);
        self::assertNotSame($owners[0], $owners[1]);
        self::assertEqualsCanonicalizing([$this->alice->id, $this->bob->id], [$owners[0], $owners[1]]);
    }

    #[Test]
    public function uneRegleFixeEnvoieToujoursAuMemeCommercial(): void
    {
        $this->assignment->create($this->admin, [
            'site' => $this->site->id,
            'type' => 'B2B',
            'mode' => ModeAttribution::Fixe->value,
            'commercial' => $this->bob->id,
            'priorite' => '1',
        ]);

        $b2b = $this->leads->findForUser($this->admin, $this->submit(['type' => 'B2B']));
        $devis = $this->leads->findForUser($this->admin, $this->submit(['type' => 'DEVIS', 'telephone' => '0706060606']));

        self::assertSame($this->bob->id, $b2b->assigneId);
        self::assertSame(StatutLead::Attribue, $b2b->statut);
        self::assertNull($devis->assigneId);
        self::assertSame(StatutLead::Nouveau, $devis->statut);
    }

    #[Test]
    public function lExportEstReserveJournaliseEtNeutraliseLesFormules(): void
    {
        $this->submit(['nom' => '=HYPERLINK("http://x")']);

        $this->expectStatus(403, fn() => $this->leads->export($this->alice, []));

        $export = $this->leads->export($this->admin, ['site' => $this->site->id, 'q' => 'HYPERLINK']);
        self::assertSame(1, $export['count']);
        self::assertStringContainsString("'=HYPERLINK", $export['csv']);
        self::assertStringStartsWith("\u{FEFF}", $export['csv']);

        $contexte = (string) $this->db->fetchValue(
            "SELECT contexte FROM audit_logs WHERE action = 'EXPORT_DEMANDES' AND user_id = ? ORDER BY id DESC LIMIT 1",
            [$this->admin->id],
        );
        self::assertStringContainsString('"lignes":1', $contexte);
        self::assertStringNotContainsString('HYPERLINK', $contexte); // la recherche libre n'est pas journalisée
    }

    #[Test]
    public function lesNumerosSontComparesAvecEtSansIndicatif(): void
    {
        self::assertSame('0707123456', Telephone::normalize('07 07-12.34 56'));
        self::assertContains('0707123456', Telephone::variants('+225 07 07 12 34 56'));
        self::assertContains('+2250707123456', Telephone::variants('0707123456'));
        self::assertSame("'+225", LeadCsv::cell('+225'));
        self::assertSame('Kouassi', LeadCsv::cell('Kouassi'));
    }

    #[Test]
    public function unCommercialRattacheQuiNeSaitPasSeConnecterNeRecoitRien(): void
    {
        // Compte invité (pas encore de mot de passe) : ignoré par le tourniquet.
        $repo = new AssignmentRepository($this->db);
        $this->db->execute('UPDATE users SET password_hash = NULL WHERE id = ?', [$this->bob->id]);

        self::assertSame([$this->alice->id], array_column($repo->commercialsForSite($this->site->id), 'id'));
    }

    /**
     * @param array<string, string> $override
     */
    private function submit(array $override = []): string
    {
        $id = $this->leads->createFromSite($this->site, [
            'type' => 'DEVIS',
            'prenom' => 'Test',
            'nom' => 'Prospect',
            'telephone' => '0707070707',
            'message' => 'Message ' . bin2hex(random_bytes(4)),
            'consentement' => '1',
            ...$override,
        ]);
        self::assertIsString($id);

        return $id;
    }

    /**
     * @param list<string> $siteIds
     */
    private function createUser(Role $role, array $siteIds): User
    {
        $id = Uuid::v7();
        $email = strtolower($role->value) . '-' . substr($id, -12) . '@rimco.test';
        $nom = 'Test ' . $role->label() . ' ' . substr($id, -4);
        $this->db->execute(
            'INSERT INTO users (id, email, nom, password_hash, role, actif) VALUES (?, ?, ?, ?, ?, 1)',
            [$id, $email, $nom, password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]), $role->value],
        );

        foreach ($siteIds as $siteId) {
            $this->db->execute('INSERT INTO user_sites (user_id, site_id) VALUES (?, ?)', [$id, $siteId]);
        }

        return new User($id, $email, $nom, $role, $siteIds);
    }

    private function expectStatus(int $status, callable $action): void
    {
        try {
            $action();
            self::fail(sprintf('Une erreur %d était attendue.', $status));
        } catch (HttpException $exception) {
            self::assertSame($status, $exception->status, $exception->getMessage());
        }
    }

    private function expectValidation(callable $action): void
    {
        try {
            $action();
            self::fail('Une erreur de validation était attendue.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
