<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Core\Database;
use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Sites\Site;
use App\Modules\Users\User;
use App\Shared\Enums\StatutLead;
use App\Shared\Pagination;

/**
 * Règles métier des demandes : création depuis un site, visibilité par utilisateur,
 * changement de statut avec historique.
 */
final class LeadService
{
    public function __construct(
        private readonly LeadRepository $leads,
        private readonly Validator $validator,
        private readonly Database $db,
    ) {}

    /**
     * @param array<string, mixed> $input
     *
     * @return string|null identifiant de la demande, ou null si c'est un robot (champ piège rempli)
     */
    public function createFromSite(Site $site, array $input): ?string
    {
        $honeypot = $input[LeadSchema::HONEYPOT] ?? null;

        if (is_string($honeypot) && trim($honeypot) !== '') {
            return null;
        }

        $data = $this->validator->validate($input, LeadSchema::create());

        if ($data['consentement'] !== true) {
            throw new ValidationException(['consentement' => 'Le consentement est obligatoire pour être recontacté.']);
        }

        return $this->db->transaction(function () use ($site, $data): string {
            $id = $this->leads->create($site->id, $data);
            $this->leads->addEvent($id, null, 'CREATION', ['site' => $site->code]);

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
        $filters = $this->validator->validate($query, LeadSchema::filters());
        $pagination = Pagination::fromQuery($query['page'] ?? 1, $query['limit'] ?? 25);

        $result = $this->leads->paginate($filters, $user->visibleSiteIds(), $pagination);

        return [...$result, 'filters' => $filters];
    }

    public function findForUser(User $user, string $id): Lead
    {
        $lead = $this->leads->find($id);

        // 404 et non 403 : on ne révèle pas l'existence d'une demande d'un autre site.
        if ($lead === null || !$user->canAccessSite($lead->siteId)) {
            throw HttpException::notFound('Demande introuvable.');
        }

        return $lead;
    }

    /**
     * @return list<array{type: string, payload: array<string, mixed>, auteur: ?string, created_at: string}>
     */
    public function historyFor(Lead $lead): array
    {
        return $this->leads->events($lead->id);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function changeStatut(User $user, string $id, array $input): Lead
    {
        $lead = $this->findForUser($user, $id);
        $data = $this->validator->validate($input, LeadSchema::changeStatut());

        /** @var StatutLead $target */
        $target = $data['statut'];

        if (!$lead->statut->canMoveTo($target)) {
            throw HttpException::conflict(sprintf(
                'Impossible de passer de « %s » à « %s ».',
                $lead->statut->label(),
                $target->label(),
            ), 'INVALID_TRANSITION');
        }

        $this->db->transaction(function () use ($lead, $user, $target, $data): void {
            $this->leads->updateStatut($lead->id, $target);
            $this->leads->addEvent($lead->id, $user->id, 'STATUT', [
                'de' => $lead->statut->value,
                'vers' => $target->value,
                'note' => $data['note'],
            ]);
        });

        return $this->findForUser($user, $id);
    }
}
