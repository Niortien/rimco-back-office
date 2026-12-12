<?php

declare(strict_types=1);

namespace App\Modules\Entretien;

use App\Core\Database;
use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Dashboard\DashboardMetrics;
use App\Modules\Leads\Lead;
use App\Modules\Leads\LeadRepository;
use App\Modules\Sites\Site;
use App\Modules\Sites\SiteRepository;
use App\Modules\Users\User;
use App\Shared\Enums\StatutRendezVous;
use App\Shared\Enums\TypeIntervention;
use App\Shared\Pagination;
use DateInterval;
use DateTimeImmutable;

/**
 * Règles métier des rendez-vous d'atelier : droits par rôle et par site, cohérence du créneau et du statut,
 * historique (création, statut + note, assignation, reprogrammation, compte rendu), lien avec une demande SAV,
 * et réception du formulaire « Prendre rendez-vous » des sites.
 */
final class EntretienService
{
    public function __construct(
        private readonly RendezVousRepository $rendezVous,
        private readonly LeadRepository $leads,
        private readonly SiteRepository $sites,
        private readonly Validator $validator,
        private readonly Database $db,
        private readonly DashboardMetrics $metrics,
        private readonly EntretienPlanning $planning,
    ) {}

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }

    // ---- Lectures ----------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $query filtres, tri et pagination (paramètres d'URL)
     *
     * @return array{items: list<RendezVous>, pagination: Pagination}
     */
    public function listForUser(User $user, array $query): array
    {
        $filters = $this->validator->validate($query, EntretienSchema::filters());

        return $this->rendezVous->paginate($filters, $user->visibleSiteIds(), Pagination::fromQuery($query['page'] ?? 1, $query['limit'] ?? 25));
    }

    /**
     * Planning de la semaine demandée (?semaine=AAAA-MM-JJ, validée comme au tableau de bord).
     *
     * @return array{monday: DateTimeImmutable, label: string, previous: string, next: string, isCurrent: bool, count: int,
     *               days: list<array{date: string, name: string, number: int, today: bool, items: list<array{rdv: RendezVous, heure: ?string, fin: ?string, confirme: bool}>}>}
     */
    public function week(User $user, mixed $param, ?DateTimeImmutable $today = null): array
    {
        $today ??= $this->now();
        $monday = $this->metrics->weekStart(is_string($param) ? $param : null, $today);
        $nextMonday = $this->metrics->shiftWeek($monday, 1);
        $items = $this->rendezVous->between($monday->format('Y-m-d'), $nextMonday->format('Y-m-d'), $user->visibleSiteIds());

        return [
            'monday' => $monday,
            'label' => $this->metrics->weekLabel($monday),
            'previous' => $this->metrics->shiftWeek($monday, -1)->format('Y-m-d'),
            'next' => $nextMonday->format('Y-m-d'),
            'isCurrent' => $monday->format('Y-m-d') === $this->metrics->mondayOf($today)->format('Y-m-d'),
            'count' => count($items),
            'days' => $this->planning->days($monday, $items, $today),
        ];
    }

    public function findForUser(User $user, string $id): RendezVous
    {
        $rdv = $this->rendezVous->find($id);

        // 404 et non 403 : on ne révèle pas l'existence d'un rendez-vous d'un autre site.
        if ($rdv === null || !EntretienAccess::canView($user, $rdv->siteId)) {
            throw HttpException::notFound('Rendez-vous introuvable.');
        }

        return $rdv;
    }

    /**
     * @return list<array{type: string, payload: array<string, mixed>, auteur: ?string, created_at: string}>
     */
    public function historyFor(RendezVous $rdv): array
    {
        return $this->rendezVous->events($rdv->id);
    }

    /**
     * Rendez-vous créés depuis une demande (fiche de la demande), limités aux sites de l'utilisateur.
     *
     * @return list<RendezVous>
     */
    public function forLead(User $user, string $leadId): array
    {
        return $this->rendezVous->forLead($leadId, $user->visibleSiteIds());
    }

    // ---- Écritures du back-office ------------------------------------------------------------------------------------

    /**
     * Création dans le back-office. Avec un créneau confirmé, le rendez-vous naît CONFIRMÉ ; sinon DEMANDE.
     *
     * @param array<string, mixed> $input
     */
    public function create(User $user, array $input): string
    {
        $this->assertCanCreate($user);
        $data = $this->validator->validate($input, EntretienSchema::rendezVous());

        $lead = is_string($data['lead']) ? $this->leadForUser($user, $data['lead']) : null;
        // Créé depuis une demande : même site que la demande (le client s'est adressé à ce site).
        $siteId = $this->editableSiteOrFail($user, $lead !== null ? $lead->siteId : (string) $data['site']);

        if ($data['consentement'] !== true) {
            throw new ValidationException(['consentement' => 'Le client doit accepter l\'utilisation de ses coordonnées pour ce rendez-vous.']);
        }

        $data = $this->complete($data, $siteId);
        $statut = $data['debutConfirme'] !== null ? StatutRendezVous::Confirme : StatutRendezVous::Demande;
        $now = $this->now()->format('Y-m-d H:i:s');

        return $this->db->transaction(function () use ($data, $siteId, $statut, $lead, $now, $user): string {
            $id = $this->rendezVous->create($siteId, $data, $statut, $lead?->id, $now, $user->id);
            $this->rendezVous->addEvent($id, $user->id, 'CREATION', [
                'source' => $lead !== null ? 'DEMANDE' : 'BACKOFFICE',
                'statut' => $statut->value,
                'note' => $data['note'],
            ]);

            if (is_string($data['assigne'])) {
                $this->rendezVous->addEvent($id, $user->id, 'ASSIGNATION', ['de' => null, 'vers' => $this->rendezVous->userName($data['assigne'])]);
            }

            if ($lead !== null) {
                $this->leads->addEvent($lead->id, $user->id, 'RENDEZ_VOUS', ['id' => $id, 'type' => $data['type']->value]);
            }

            return $id;
        });
    }

    /**
     * Enregistre la fiche ; un bouton de statut de l'en-tête envoie le même formulaire avec « transition » :
     * les champs sont enregistrés PUIS le statut change (un compte rendu tapé avant « Terminer » n'est jamais perdu).
     *
     * @param array<string, mixed> $input
     *
     * @return StatutRendezVous|null nouveau statut si une transition a eu lieu
     */
    public function update(User $user, string $id, array $input): ?StatutRendezVous
    {
        $rdv = $this->findForUser($user, $id);
        $this->assertCanEdit($user, $rdv->siteId);

        // Le site ne change pas après création (droits et planning en dépendent) ; la case de consentement n'est lue qu'à la création.
        $data = $this->validator->validate([...$input, 'site' => $rdv->siteId, 'lead' => null], EntretienSchema::rendezVous());
        $target = $data['transition'] instanceof StatutRendezVous ? $data['transition'] : null;

        if ($target !== null && !$rdv->statut->canMoveTo($target)) {
            throw HttpException::conflict(sprintf(
                'Impossible de passer de « %s » à « %s ».',
                $rdv->statut->label(),
                $target->label(),
            ), 'INVALID_TRANSITION');
        }

        // Confirmer sans créneau : on reprend le souhait du client s'il est complet (date ET heure).
        if ($target === StatutRendezVous::Confirme && $data['debutConfirme'] === null
            && is_string($data['dateSouhaitee']) && is_string($data['heureSouhaitee'])) {
            $data['debutConfirme'] = $data['dateSouhaitee'] . ' ' . substr($data['heureSouhaitee'], 0, 5) . ':00';
        }

        $data = $this->complete($data, $rdv->siteId);
        $this->assertCoherent($target ?? $rdv->statut, $data);

        $this->db->transaction(function () use ($rdv, $data, $target, $user): void {
            $this->rendezVous->update($rdv->id, $data);
            $this->recordChanges($rdv, $data, $user);

            if ($target !== null) {
                $this->rendezVous->updateStatut($rdv->id, $target);
                $this->rendezVous->addEvent($rdv->id, $user->id, 'STATUT', [
                    'de' => $rdv->statut->value,
                    'vers' => $target->value,
                    'note' => $data['note'],
                ]);
            } elseif (is_string($data['note'])) {
                $this->rendezVous->addEvent($rdv->id, $user->id, 'NOTE', ['note' => $data['note']]);
            }
        });

        return $target;
    }

    /**
     * Suppression physique : administrateur et rendez-vous ANNULÉ seulement (sinon : annuler).
     */
    public function delete(User $user, string $id): RendezVous
    {
        $rdv = $this->findForUser($user, $id);

        if (!$user->role->canDeleteRendezVous()) {
            throw HttpException::forbidden('Seul un administrateur supprime un rendez-vous : annule-le plutôt.');
        }

        if (!EntretienAccess::canDelete($user, $rdv->siteId, $rdv->statut)) {
            throw HttpException::conflict(
                sprintf('Seul un rendez-vous annulé se supprime. Celui-ci est « %s ».', mb_strtolower($rdv->statut->label())),
                'RENDEZ_VOUS_NOT_CANCELLED',
            );
        }

        $this->rendezVous->delete($rdv->id);

        return $rdv;
    }

    // ---- API des sites -----------------------------------------------------------------------------------------------

    /**
     * Formulaire « Prendre rendez-vous » d'un site.
     *
     * @param array<string, mixed> $input
     *
     * @return string|null identifiant du rendez-vous, ou null si c'est un robot (champ piège rempli)
     */
    public function createFromSite(Site $site, array $input, ?DateTimeImmutable $now = null): ?string
    {
        $honeypot = $input[EntretienSchema::HONEYPOT] ?? null;

        if (is_string($honeypot) && trim($honeypot) !== '') {
            return null;
        }

        $data = $this->validator->validate($input, EntretienSchema::api());

        if ($data['consentement'] !== true) {
            throw new ValidationException(['consentement' => 'Le consentement est obligatoire pour prendre rendez-vous.']);
        }

        $now ??= $this->now();
        $today = $now->format('Y-m-d');
        $horizon = $now->add(new DateInterval('P' . EntretienSchema::HORIZON_JOURS . 'D'))->format('Y-m-d');

        if ($data['dateSouhaitee'] < $today) {
            throw new ValidationException(['dateSouhaitee' => 'La date souhaitée ne peut pas être passée.']);
        }

        if ($data['dateSouhaitee'] > $horizon) {
            throw new ValidationException(['dateSouhaitee' => 'La date souhaitée doit être dans l\'année qui vient.']);
        }

        $this->assertAnnee($data['annee'], $now);
        $record = [
            ...$data,
            'immatriculation' => EntretienSchema::immatriculation($data['immatriculation']),
            'heureSouhaitee' => is_string($data['heureSouhaitee']) ? substr($data['heureSouhaitee'], 0, 5) : null,
            'description' => $data['message'],
        ];

        return $this->db->transaction(function () use ($site, $record, $now): string {
            $id = $this->rendezVous->create($site->id, $record, StatutRendezVous::Demande, null, $now->format('Y-m-d H:i:s'), null);
            $this->rendezVous->addEvent($id, null, 'CREATION', ['source' => 'SITE', 'site' => $site->code, 'statut' => StatutRendezVous::Demande->value]);

            return $id;
        });
    }

    // ---- Formulaire : listes proposées et pré-remplissage ------------------------------------------------------------

    /**
     * @return list<Site>
     */
    public function editableSites(User $user): array
    {
        return $user->role->canManageEntretien() ? $this->sites->all($user->visibleSiteIds()) : [];
    }

    /**
     * @return list<Site>
     */
    public function visibleSites(User $user): array
    {
        return $this->sites->all($user->visibleSiteIds());
    }

    /**
     * @return list<array{id: string, nom: string, role: string}>
     */
    public function assignableUsers(User $user, ?string $siteId): array
    {
        return $this->rendezVous->assignableUsers($siteId !== null ? [$siteId] : $user->visibleSiteIds());
    }

    /**
     * @return list<array{id: string, nom: string, marque: string}>
     */
    public function selectableModeles(User $user, ?string $siteId): array
    {
        return $this->rendezVous->selectableModeles($siteId !== null ? [$siteId] : $user->visibleSiteIds());
    }

    /**
     * Valeurs initiales du formulaire de création à partir d'une demande (bouton « Créer un rendez-vous » d'une demande SAV).
     *
     * @return array{values: array<string, string>, lead: Lead}
     */
    public function prefillFromLead(User $user, string $leadId): array
    {
        $lead = $this->leadForUser($user, $leadId);

        return [
            'lead' => $lead,
            'values' => array_map('strval', array_filter([
                'lead' => $lead->id,
                'site' => $lead->siteId,
                'prenom' => $lead->prenom,
                'nom' => $lead->nom,
                'telephone' => $lead->telephone,
                'email' => $lead->email,
                'vehicule' => $lead->modele,
                'agence' => $lead->agence,
                'description' => $lead->message,
                'dateSouhaitee' => $lead->dateSouhaitee,
                // Le client a déjà donné son consentement dans le formulaire du site.
                'consentement' => '1',
            ], static fn(?string $value): bool => $value !== null && $value !== '')),
        ];
    }

    public function assertCanCreate(User $user): void
    {
        if (!EntretienAccess::canCreate($user)) {
            throw HttpException::forbidden('Aucun site ne t\'est attribué : impossible de créer un rendez-vous.');
        }
    }

    // ---- Règles internes ---------------------------------------------------------------------------------------------

    /**
     * Normalise et vérifie les champs liés au site (modèle du catalogue, personne assignée) et au calendrier.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function complete(array $data, string $siteId): array
    {
        $data['immatriculation'] = EntretienSchema::immatriculation($data['immatriculation']);
        $data['heureSouhaitee'] = is_string($data['heureSouhaitee']) ? substr($data['heureSouhaitee'], 0, 5) : null;
        $data['montantFacture'] = EntretienSchema::montant($data['montantFacture']);
        $this->assertAnnee($data['annee'], $this->now());

        if ($data['montantFacture'] !== null && $data['montantFacture'] > EntretienSchema::MONTANT_MAX) {
            throw new ValidationException(['montantFacture' => 'Montant trop élevé.']);
        }

        if (is_string($data['modele']) && !$this->rendezVous->modeleBelongsToSite($data['modele'], $siteId)) {
            throw new ValidationException(['modele' => 'Choisis un modèle d\'une marque affichée par ce site.']);
        }

        if (is_string($data['assigne']) && !$this->rendezVous->userCanBeAssigned($data['assigne'], $siteId)) {
            throw new ValidationException(['assigne' => 'Choisis une personne qui a accès à ce site.']);
        }

        // Créneau confirmé sans durée : durée habituelle du type d'intervention.
        if ($data['debutConfirme'] !== null && $data['dureeMinutes'] === null && $data['type'] instanceof TypeIntervention) {
            $data['dureeMinutes'] = $data['type']->dureeEstimee();
        }

        return $data;
    }

    /**
     * Un rendez-vous confirmé (ou plus loin) garde un créneau ; on ne termine pas sans compte rendu.
     *
     * @param array<string, mixed> $data
     */
    private function assertCoherent(StatutRendezVous $statut, array $data): void
    {
        $needsSlot = in_array($statut, [StatutRendezVous::Confirme, StatutRendezVous::EnAtelier, StatutRendezVous::Termine, StatutRendezVous::Restitue], true);

        if ($needsSlot && $data['debutConfirme'] === null) {
            throw new ValidationException(['debutConfirme' => 'Indique le créneau confirmé (date et heure) : un rendez-vous confirmé en a toujours un.']);
        }

        $needsReport = $statut === StatutRendezVous::Termine || $statut === StatutRendezVous::Restitue;

        if ($needsReport && !is_string($data['compteRendu'])) {
            throw new ValidationException(['compteRendu' => 'Écris le compte rendu de l\'intervention avant de la terminer.']);
        }
    }

    private function assertAnnee(mixed $annee, DateTimeImmutable $now): void
    {
        if (is_int($annee) && $annee > (int) $now->format('Y') + 1) {
            throw new ValidationException(['annee' => 'Année du véhicule invalide.']);
        }
    }

    /**
     * Événements d'historique pour ce qui a changé : assignation, créneau (premier ou reprogrammation), compte rendu, montant.
     *
     * @param array<string, mixed> $data
     */
    private function recordChanges(RendezVous $before, array $data, User $user): void
    {
        $assigne = is_string($data['assigne']) ? $data['assigne'] : null;

        if ($assigne !== $before->assigneId) {
            $this->rendezVous->addEvent($before->id, $user->id, 'ASSIGNATION', [
                'de' => $before->assigneNom,
                'vers' => $this->rendezVous->userName($assigne),
            ]);
        }

        $debut = is_string($data['debutConfirme']) ? $data['debutConfirme'] : null;

        if ($debut !== $before->debutConfirme) {
            $this->rendezVous->addEvent($before->id, $user->id, $before->debutConfirme === null ? 'CRENEAU' : 'REPROGRAMMATION', [
                'de' => $before->debutConfirme,
                'vers' => $debut,
            ]);
        }

        $compteRendu = is_string($data['compteRendu']) ? $data['compteRendu'] : null;

        if ($compteRendu !== null && $compteRendu !== $before->compteRendu) {
            $this->rendezVous->addEvent($before->id, $user->id, 'COMPTE_RENDU', [
                'extrait' => mb_strimwidth($compteRendu, 0, 160, '…'),
            ]);
        }

        if ($data['montantFacture'] !== $before->montantFacture) {
            $this->rendezVous->addEvent($before->id, $user->id, 'MONTANT', ['de' => $before->montantFacture, 'vers' => $data['montantFacture']]);
        }
    }

    private function leadForUser(User $user, string $leadId): Lead
    {
        $lead = $this->leads->find($leadId);

        if ($lead === null || !$user->canAccessSite($lead->siteId)) {
            throw HttpException::notFound('Demande introuvable.');
        }

        return $lead;
    }

    /**
     * Site choisi dans le formulaire : il doit exister et l'utilisateur doit pouvoir y travailler.
     */
    private function editableSiteOrFail(User $user, string $siteId): string
    {
        if (!EntretienAccess::canEdit($user, $siteId) || $this->sites->all([$siteId]) === []) {
            throw new ValidationException(['site' => 'Choisis un de tes sites.']);
        }

        return $siteId;
    }

    private function assertCanEdit(User $user, string $siteId): void
    {
        if (!EntretienAccess::canEdit($user, $siteId)) {
            throw HttpException::forbidden('Ton rôle ne permet pas de modifier ce rendez-vous.');
        }
    }
}
