<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Core\Database;
use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Notifications\NotificationRepository;
use App\Modules\Sites\Site;
use App\Modules\Users\User;
use App\Shared\Auth\Authorizer;
use App\Shared\Enums\MotifPerte;
use App\Shared\Enums\Permission;
use App\Shared\Enums\StatutLead;
use App\Shared\Enums\TypeLead;
use App\Shared\Pagination;
use DateTimeImmutable;

/**
 * Règles métier des demandes : réception depuis un site (doublons, essai, attribution automatique),
 * visibilité par utilisateur, suivi (statut, contacts, prochaine action, essai), attribution manuelle, export.
 */
final class LeadService
{
    /** Même numéro sur le même site pendant cette durée : demande signalée comme doublon (jamais bloquée). */
    public const int DUPLICATE_DAYS = 30;

    /** Formulaire identique renvoyé pendant cette durée (double clic, réseau lent) : aucune nouvelle demande. */
    public const int RESUBMIT_MINUTES = 10;

    public function __construct(
        private readonly LeadRepository $leads,
        private readonly Validator $validator,
        private readonly Database $db,
        private readonly AssignmentService $assignment,
        private readonly AssignmentRepository $assignments,
        private readonly NotificationRepository $notifications,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @param array<string, mixed> $input
     *
     * @return string|null identifiant de la demande, ou null si c'est un robot (champ piège rempli)
     */
    public function createFromSite(Site $site, array $input, ?DateTimeImmutable $now = null): ?string
    {
        $honeypot = $input[LeadSchema::HONEYPOT] ?? null;

        if (is_string($honeypot) && trim($honeypot) !== '') {
            return null;
        }

        $data = $this->validator->validate($input, LeadSchema::create());

        if ($data['consentement'] !== true) {
            throw new ValidationException(['consentement' => 'Le consentement est obligatoire pour être recontacté.']);
        }

        /** @var TypeLead $type */
        $type = $data['type'];
        $telephone = (string) $data['telephone'];
        $now ??= new DateTimeImmutable('now');

        return $this->db->transaction(function () use ($site, $data, $type, $telephone, $now): string {
            $identical = $this->leads->findIdentical(
                $site->id,
                $telephone,
                $type->value,
                is_string($data['message']) ? $data['message'] : null,
                $now->modify('-' . self::RESUBMIT_MINUTES . ' minutes')->format('Y-m-d H:i:s'),
            );

            if ($identical !== null) {
                return $identical;
            }

            $doublon = $this->leads->findRecentByPhone(
                $site->id,
                $telephone,
                $now->modify('-' . self::DUPLICATE_DAYS . ' days')->format('Y-m-d H:i:s'),
            );
            $id = $this->leads->create($site->id, $data, $doublon);
            $this->leads->addEvent($id, null, 'CREATION', ['site' => $site->code]);

            if ($doublon !== null) {
                $this->leads->addEvent($id, null, 'DOUBLON', ['de' => $doublon]);
            }

            if ($type === TypeLead::Essai) {
                $dateSouhaitee = is_string($data['dateSouhaitee']) ? $data['dateSouhaitee'] : null;
                $this->leads->createTestDrive($id, $site->id, is_string($data['modele']) ? $data['modele'] : null, $dateSouhaitee);
            }

            $assignee = $this->assignment->pickAssignee($site->id, $type, is_string($data['agence']) ? $data['agence'] : null);

            if ($assignee !== null) {
                $this->applyAssignment($id, $site->nom, $type, StatutLead::Nouveau, $assignee, null);
            }

            return $id;
        });
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array{items: list<Lead>, pagination: Pagination, filters: array<string, mixed>}
     */
    public function listForUser(User $user, array $query): array
    {
        $owner = $this->ownerScope($user);
        $filters = $this->validator->validate($query, LeadSchema::filters());
        $pagination = Pagination::fromQuery($query['page'] ?? 1, $query['limit'] ?? 25);

        $result = $this->leads->paginate($filters, $user->visibleSiteIds(), $pagination, $owner);

        return [...$result, 'filters' => $filters];
    }

    public function findForUser(User $user, string $id): Lead
    {
        $owner = $this->ownerScope($user);
        $lead = $this->leads->find($id);

        // 404 et non 403 : on ne révèle pas l'existence d'une demande d'un autre site ou d'un autre commercial.
        if ($lead === null || !$user->canAccessSite($lead->siteId) || ($owner !== null && $lead->assigneId !== $owner)) {
            throw HttpException::notFound('Demande introuvable.');
        }

        return $lead;
    }

    /**
     * Périmètre de lecture : null = toutes les demandes des sites visibles ; sinon seulement celles attribuées à cet utilisateur.
     */
    public function ownerScope(User $user): ?string
    {
        if ($user->can(Permission::LeadsReadAll)) {
            return null;
        }

        if ($user->can(Permission::LeadsReadAssigned)) {
            return $user->id;
        }

        throw HttpException::forbidden('Ton rôle ne permet pas de voir les demandes.');
    }

    /**
     * @return list<array{type: string, payload: array<string, mixed>, auteur: ?string, created_at: string}>
     */
    public function historyFor(Lead $lead): array
    {
        return $this->leads->events($lead->id);
    }

    /**
     * @return list<array{canal: CanalContact, resultat: ResultatContact, note: ?string, auteur: ?string, created_at: string}>
     */
    public function activitiesFor(Lead $lead): array
    {
        return $this->leads->activities($lead->id);
    }

    public function testDriveFor(Lead $lead): ?TestDrive
    {
        return $this->leads->findTestDrive($lead->id);
    }

    /**
     * Commerciaux à qui la demande peut être attribuée (actifs et rattachés à son site).
     *
     * @return list<array{id: string, nom: string}>
     */
    public function assignableFor(Lead $lead): array
    {
        return $this->assignments->commercialsForSite($lead->siteId);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function changeStatut(User $user, string $id, array $input): Lead
    {
        Authorizer::require($user, Permission::LeadsUpdate);
        $lead = $this->findForUser($user, $id);
        $data = $this->validator->validate($input, LeadSchema::changeStatut());

        /** @var StatutLead $target */
        $target = $data['statut'];
        $motif = $data['motif'] instanceof MotifPerte ? $data['motif'] : null;

        if (!$lead->statut->canMoveTo($target)) {
            throw HttpException::conflict(sprintf(
                'Impossible de passer de « %s » à « %s ».',
                $lead->statut->label(),
                $target->label(),
            ), 'INVALID_TRANSITION');
        }

        if ($target === StatutLead::Perdu && ($motif === null || $motif === MotifPerte::NonRenseigne)) {
            throw new ValidationException(['motif' => 'Indique pourquoi la demande est perdue.']);
        }

        $this->db->transaction(function () use ($lead, $user, $target, $data, $motif): void {
            $this->leads->updateStatut($lead->id, $target, $motif);
            $this->leads->addEvent($lead->id, $user->id, 'STATUT', [
                'de' => $lead->statut->value,
                'vers' => $target->value,
                'note' => $data['note'],
                'motif' => $target === StatutLead::Perdu ? $motif?->value : null,
            ]);
        });

        return $this->findForUser($user, $id);
    }

    /**
     * Attribution manuelle (ou retrait si aucun commercial n'est choisi).
     *
     * @param array<string, mixed> $input
     */
    public function assign(User $user, string $id, array $input): Lead
    {
        Authorizer::require($user, Permission::LeadsAssign);
        $lead = $this->findForUser($user, $id);
        $data = $this->validator->validate($input, LeadSchema::assign());
        $commercialId = is_string($data['commercial']) ? $data['commercial'] : null;

        if ($commercialId === $lead->assigneId) {
            return $lead;
        }

        $this->db->transaction(function () use ($user, $lead, $commercialId): void {
            if ($commercialId === null) {
                $this->leads->assign($lead->id, null);

                if ($lead->statut === StatutLead::Attribue) {
                    $this->leads->updateStatut($lead->id, StatutLead::Nouveau);
                }

                $this->leads->addEvent($lead->id, $user->id, 'ATTRIBUTION', ['vers' => null]);

                return;
            }

            $commercial = null;

            foreach ($this->assignments->commercialsForSite($lead->siteId) as $candidate) {
                if ($candidate['id'] === $commercialId) {
                    $commercial = $candidate;
                }
            }

            if ($commercial === null) {
                throw new ValidationException(['commercial' => 'Choisis un commercial actif rattaché au site de la demande.']);
            }

            $this->applyAssignment($lead->id, $lead->siteNom, $lead->type, $lead->statut, $commercial, $user->id);
        });

        $this->audit->record($user->id, AuditAction::DemandeAttribuee, 'lead', $lead->id, contexte: [
            'attribuee' => $commercialId !== null,
        ]);

        return $this->findForUser($user, $id);
    }

    /**
     * Tentative de contact. Une demande pas encore jointe avance d'elle-même (Contacté ou À rappeler).
     *
     * @param array<string, mixed> $input
     */
    public function addActivity(User $user, string $id, array $input): Lead
    {
        Authorizer::require($user, Permission::LeadsUpdate);
        $lead = $this->findForUser($user, $id);
        $data = $this->validator->validate($input, LeadSchema::activity());

        /** @var CanalContact $canal */
        $canal = $data['canal'];
        /** @var ResultatContact $resultat */
        $resultat = $data['resultat'];
        $action = is_string($data['prochaineAction']) && trim($data['prochaineAction']) !== '' ? trim($data['prochaineAction']) : null;
        $actionLe = is_string($data['prochaineActionLe']) ? $data['prochaineActionLe'] : null;

        if ($actionLe !== null && $action === null) {
            $action = 'Rappeler le client';
        }

        $this->db->transaction(function () use ($lead, $user, $canal, $resultat, $data, $action, $actionLe): void {
            $this->leads->addActivity($lead->id, $user->id, $canal, $resultat, is_string($data['note']) ? $data['note'] : null);
            $this->leads->updateNextAction($lead->id, $action, $actionLe);
            $next = $resultat->statutApres($lead->statut);

            if ($next !== null) {
                $this->leads->updateStatut($lead->id, $next);
                $this->leads->addEvent($lead->id, $user->id, 'STATUT', [
                    'de' => $lead->statut->value,
                    'vers' => $next->value,
                    'note' => $canal->label() . ' : ' . mb_strtolower($resultat->label()),
                ]);
            }
        });

        return $this->findForUser($user, $id);
    }

    /**
     * Essai routier : confirmer (date obligatoire), réaliser, absence, annulation.
     * La confirmation n'est possible que par un utilisateur connecté, jamais depuis l'API publique.
     *
     * @param array<string, mixed> $input
     */
    public function updateTestDrive(User $user, string $id, array $input): TestDrive
    {
        Authorizer::require($user, Permission::LeadsUpdate);
        $lead = $this->findForUser($user, $id);
        $data = $this->validator->validate($input, LeadSchema::testDrive());

        /** @var StatutEssai $target */
        $target = $data['statut'];
        $datePrevue = is_string($data['datePrevue']) ? $data['datePrevue'] : null;
        $essai = $this->leads->findTestDrive($lead->id);
        $current = $essai->statut ?? StatutEssai::AConfirmer;

        if (!in_array($target, $current->nextAllowed(), true)) {
            throw HttpException::conflict(sprintf(
                'Impossible de passer l\'essai de « %s » à « %s ».',
                $current->label(),
                $target->label(),
            ), 'INVALID_TRANSITION');
        }

        if ($target === StatutEssai::Confirme && $datePrevue === null) {
            throw new ValidationException(['datePrevue' => 'Indique la date et l\'heure de l\'essai.']);
        }

        $this->db->transaction(function () use ($lead, $user, $essai, $target, $datePrevue, $data): void {
            if ($essai === null) {
                $this->leads->createTestDrive($lead->id, $lead->siteId, $lead->modele, $lead->dateSouhaitee);
            }

            $this->leads->updateTestDrive(
                $lead->id,
                $target,
                $datePrevue,
                is_string($data['note']) ? $data['note'] : null,
                $target === StatutEssai::Confirme ? $user->id : null,
            );
            $this->leads->addEvent($lead->id, $user->id, 'ESSAI', ['statut' => $target->value, 'date' => $datePrevue]);

            $leadTarget = match ($target) {
                StatutEssai::Confirme => StatutLead::EssaiPlanifie,
                StatutEssai::Realise => StatutLead::EssaiRealise,
                StatutEssai::Absent => StatutLead::ARappeler,
                default => null,
            };

            if ($leadTarget !== null && $lead->statut->canMoveTo($leadTarget)) {
                $this->leads->updateStatut($lead->id, $leadTarget);
                $this->leads->addEvent($lead->id, $user->id, 'STATUT', [
                    'de' => $lead->statut->value,
                    'vers' => $leadTarget->value,
                    'note' => 'Essai : ' . mb_strtolower($target->label()),
                ]);
            }
        });

        $this->audit->record($user->id, AuditAction::EssaiModifie, 'lead', $lead->id, contexte: ['statut' => $target->value]);

        $updated = $this->leads->findTestDrive($lead->id);
        assert($updated !== null);

        return $updated;
    }

    /**
     * Export CSV des demandes filtrées. Limité à LeadRepository::EXPORT_MAX lignes, journalisé.
     *
     * @param array<string, mixed> $query
     *
     * @return array{csv: string, count: int}
     */
    public function export(User $user, array $query): array
    {
        Authorizer::require($user, Permission::LeadsExport);
        $filters = $this->validator->validate($query, LeadSchema::filters());
        $leads = $this->leads->forExport($filters, $user->visibleSiteIds(), $this->ownerScope($user));

        if (count($leads) > LeadRepository::EXPORT_MAX) {
            throw new ValidationException(['export' => sprintf(
                'Plus de %s demandes : affine les filtres (site, type, statut) avant d\'exporter.',
                number_format(LeadRepository::EXPORT_MAX, 0, ',', ' '),
            )]);
        }

        $csv = LeadCsv::build($leads);

        // Ni la recherche libre (elle peut contenir un nom ou un numéro), ni aucune coordonnée dans le journal.
        $this->audit->record($user->id, AuditAction::ExportDemandes, 'leads', null, contexte: [
            'lignes' => count($leads),
            'statut' => $filters['statut'] instanceof StatutLead ? $filters['statut']->value : null,
            'type' => $filters['type'] instanceof TypeLead ? $filters['type']->value : null,
            'site' => $filters['site'],
            'recherche' => is_string($filters['q']),
        ]);

        return ['csv' => $csv, 'count' => count($leads)];
    }

    /**
     * @param array{id: string, nom: string} $commercial
     */
    private function applyAssignment(string $leadId, string $siteNom, TypeLead $type, StatutLead $current, array $commercial, ?string $actorId): void
    {
        $this->leads->assign($leadId, $commercial['id']);

        if ($current === StatutLead::Nouveau) {
            $this->leads->updateStatut($leadId, StatutLead::Attribue);
        }

        $this->leads->addEvent($leadId, $actorId, 'ATTRIBUTION', ['vers' => $commercial['nom'], 'auto' => $actorId === null]);
        // Titre sans coordonnée du client : le détail s'ouvre par le lien, avec contrôle d'accès.
        $this->notifications->notify(
            $commercial['id'],
            'ATTRIBUTION',
            sprintf('Nouvelle demande pour vous : %s · %s', $type->label(), $siteNom),
            '/leads/' . $leadId,
        );
    }
}
