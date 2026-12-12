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
use App\Shared\Enums\MotifPerte;
use App\Shared\Enums\Permission;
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
        private readonly AssignmentRepository $assignments,
    ) {}

    private const array QUERY_KEYS = ['statut', 'type', 'site', 'assigne', 'relance', 'q', 'page', 'limit', 'tri', 'ordre'];

    /**
     * GET /leads : page HTML, ou JSON { data, meta } pour le tableau TanStack (header Accept: application/json).
     * La page HTML embarque la première page en JSON : le tableau s'affiche sans requête supplémentaire.
     */
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $query = [];

        foreach (self::QUERY_KEYS as $key) {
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
            // Filtre et colonne « Commercial » : utiles seulement à qui voit toutes les demandes
            'commercials' => $user->can(Permission::LeadsReadAll) ? $this->assignments->commercials($user->visibleSiteIds()) : [],
            'canExport' => $user->can(Permission::LeadsExport),
            'canAssign' => $user->can(Permission::LeadsAssign),
        ]));
    }

    /**
     * POST /leads/export : CSV des demandes filtrées (confirmation obligatoire, journalisé).
     */
    public function export(Request $request): Response
    {
        if ($request->input('confirmer') !== '1') {
            $this->session->flash('error', 'Coche la case de confirmation pour exporter des données personnelles.');

            return Response::redirect('/leads');
        }

        $query = [];

        foreach (['statut', 'type', 'site', 'assigne', 'relance', 'q'] as $key) {
            $value = $request->input($key);
            $query[$key] = is_string($value) && $value !== '' ? $value : null;
        }

        try {
            $export = $this->leads->export($this->user($request), $query);
        } catch (ValidationException $exception) {
            $this->session->flash('error', implode(' ', $exception->errors));

            return Response::redirect('/leads');
        }

        $filename = sprintf('demandes-%s.csv', date('Y-m-d-His'));

        return new Response($export['csv'], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function assign(Request $request): Response
    {
        $id = $request->uuidParam('id');

        return $this->act($id, fn() => $this->leads->assign($this->user($request), $id, $request->all()), 'Attribution enregistrée.');
    }

    public function addActivity(Request $request): Response
    {
        $id = $request->uuidParam('id');

        return $this->act($id, fn() => $this->leads->addActivity($this->user($request), $id, $request->all()), 'Contact enregistré.');
    }

    public function updateTestDrive(Request $request): Response
    {
        $id = $request->uuidParam('id');

        return $this->act($id, fn() => $this->leads->updateTestDrive($this->user($request), $id, $request->all()), 'Essai mis à jour.');
    }

    /**
     * Exécute une action de la fiche puis y revient ; les erreurs s'affichent en message (une 404 reste une 404).
     */
    private function act(string $id, callable $action, string $success): Response
    {
        try {
            $action();
            $this->session->flash('success', $success);
        } catch (ValidationException $exception) {
            $this->session->flash('error', implode(' ', $exception->errors));
        } catch (HttpException $exception) {
            if ($exception->status === 404) {
                throw $exception;
            }
            $this->session->flash('error', $exception->getMessage());
        }

        return Response::redirect('/leads/' . $id);
    }

    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $lead = $this->leads->findForUser($user, $request->uuidParam('id'));

        return Response::html($this->view->render('Leads::show', [
            'title' => $lead->nomComplet(),
            'lead' => $lead,
            'history' => $this->leads->historyFor($lead),
            'activities' => $this->leads->activitiesFor($lead),
            'testDrive' => $this->leads->testDriveFor($lead),
            'canUpdate' => $user->can(Permission::LeadsUpdate),
            'canAssign' => $user->can(Permission::LeadsAssign),
            'assignable' => $user->can(Permission::LeadsAssign) ? $this->leads->assignableFor($lead) : [],
            'motifs' => MotifPerte::selectable(),
            'now' => date('Y-m-d H:i:s'),
            // Module Entretien : rendez-vous d'atelier créés depuis cette demande, et bouton « Créer un rendez-vous » (SAV)
            'rendezVous' => $this->entretien->forLead($user, $lead->id),
            'canCreateRendezVous' => EntretienAccess::canEdit($user, $lead->siteId),
        ]));
    }

    public function changeStatut(Request $request): Response
    {
        $id = $request->uuidParam('id');
        $user = $this->user($request);

        return $this->act($id, function () use ($user, $id, $request): void {
            $lead = $this->leads->changeStatut($user, $id, $request->all());
            $this->audit->record($user->id, AuditAction::StatutDemandeModifie, 'lead', $id, contexte: [
                'statut' => $lead->statut->value,
            ]);
        }, 'Statut mis à jour.');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->attribute('user');
    }
}
