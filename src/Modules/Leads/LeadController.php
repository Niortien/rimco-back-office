<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Entretien\EntretienAccess;
use App\Modules\Entretien\EntretienService;
use App\Modules\Sites\SiteRepository;
use App\Modules\Users\User;
use App\Shared\Enums\StatutLead;
use App\Shared\Enums\TypeLead;

/**
 * Écrans du back-office : liste, détail et changement de statut des demandes.
 */
final class LeadController
{
    public function __construct(
        private readonly LeadService $leads,
        private readonly EntretienService $entretien,
        private readonly SiteRepository $sites,
        private readonly Session $session,
        private readonly View $view,
        private readonly AuditLog $audit,
    ) {}

    /**
     * GET /leads : page HTML, ou JSON { data, meta } pour le tableau TanStack (header Accept: application/json).
     * La page HTML embarque la première page en JSON : le tableau s'affiche sans requête supplémentaire.
     */
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $query = [];

        foreach (['statut', 'type', 'site', 'q', 'page', 'limit', 'tri', 'ordre'] as $key) {
            $query[$key] = $request->query($key);
        }

        if ($request->expectsJson()) {
            // En JSON, un filtre invalide renvoie une 422 explicite (gérée par le Kernel).
            $result = $this->leads->listForUser($user, $query);

            // Même URL pour le HTML et le JSON : « Vary » évite que le navigateur ou un proxy les confonde en cache.
            return Response::json(
                array_map(static fn(Lead $lead): array => $lead->toListArray(), $result['items']),
                $result['pagination']->meta(),
            )->withHeader('Vary', 'Accept, X-Requested-With');
        }

        try {
            $result = $this->leads->listForUser($user, $query);
        } catch (ValidationException) {
            // Filtre trafiqué dans l'URL : on repart d'une liste sans filtre.
            return Response::redirect('/leads');
        }

        return Response::html($this->view->render('Leads::index', [
            'title' => 'Demandes',
            'leads' => $result['items'],
            'pagination' => $result['pagination'],
            'initialPage' => [
                'data' => array_map(static fn(Lead $lead): array => $lead->toListArray(), $result['items']),
                'meta' => $result['pagination']->meta(),
            ],
            'query' => array_filter($query, static fn(mixed $v): bool => is_string($v) && $v !== ''),
            'sites' => $this->sites->all($user->visibleSiteIds()),
            'statuts' => StatutLead::cases(),
            'types' => TypeLead::cases(),
        ]));
    }

    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $lead = $this->leads->findForUser($user, $request->uuidParam('id'));

        return Response::html($this->view->render('Leads::show', [
            'title' => $lead->nomComplet(),
            'lead' => $lead,
            'history' => $this->leads->historyFor($lead),
            // Module Entretien : rendez-vous d'atelier créés depuis cette demande, et bouton « Créer un rendez-vous » (SAV)
            'rendezVous' => $this->entretien->forLead($user, $lead->id),
            'canCreateRendezVous' => EntretienAccess::canEdit($user, $lead->siteId),
        ]));
    }

    public function changeStatut(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $this->leads->changeStatut($this->user($request), $id, $request->all());
            $statut = $request->input('statut');
            $this->audit->record($this->user($request)->id, AuditAction::StatutDemandeModifie, 'lead', $id, contexte: [
                'statut' => is_string($statut) ? $statut : null,
            ]);
            $this->session->flash('success', 'Statut mis à jour.');
        } catch (HttpException $exception) {
            // Une demande introuvable reste une vraie 404 ; le reste s'affiche en message sur la page.
            if ($exception->status === 404) {
                throw $exception;
            }
            $this->session->flash('error', $exception->getMessage());
        }

        return Response::redirect('/leads/' . $id);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->attribute('user');
    }
}
