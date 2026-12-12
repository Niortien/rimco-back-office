<?php

declare(strict_types=1);

namespace App\Modules\Entretien;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Leads\Lead;
use App\Modules\Users\User;
use App\Shared\Enums\StatutRendezVous;
use App\Shared\Enums\TypeIntervention;

/**
 * Écrans de l'atelier : planning de la semaine + liste (/entretien), création, fiche (modification, statut,
 * assignation, compte rendu), suppression d'un rendez-vous annulé (administrateur).
 *
 * Formulaires refusés : valeurs et erreurs gardées en session (« entretien_form ») et réaffichées après la redirection.
 */
final class EntretienController
{
    private const string FORM_STATE = 'entretien_form';

    public function __construct(
        private readonly EntretienService $entretien,
        private readonly EntretienPlanning $planning,
        private readonly Session $session,
        private readonly View $view,
        private readonly AuditLog $audit,
    ) {}

    /**
     * GET /entretien : planning de la semaine + tableau (HTML), ou JSON { data, meta } pour le tableau TanStack.
     */
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $query = [];

        foreach (['site', 'statut', 'type', 'q', 'page', 'limit', 'tri', 'ordre'] as $key) {
            $query[$key] = $request->query($key);
        }

        if ($request->expectsJson()) {
            $result = $this->entretien->listForUser($user, $query);

            return Response::json(
                array_map(static fn(RendezVous $rdv): array => $rdv->toListArray(), $result['items']),
                $result['pagination']->meta(),
            )->withHeader('Vary', 'Accept, X-Requested-With');
        }

        try {
            $result = $this->entretien->listForUser($user, $query);
        } catch (ValidationException) {
            return Response::redirect('/entretien');
        }

        $semaine = $request->query('semaine');

        return Response::html($this->view->render('Entretien::index', [
            'title' => 'Entretien',
            'week' => $this->entretien->week($user, $semaine),
            'planning' => $this->planning,
            'items' => $result['items'],
            'pagination' => $result['pagination'],
            'initialPage' => [
                'data' => array_map(static fn(RendezVous $rdv): array => $rdv->toListArray(), $result['items']),
                'meta' => $result['pagination']->meta(),
            ],
            'query' => array_filter($query, static fn(mixed $v): bool => is_string($v) && $v !== ''),
            'semaine' => is_string($semaine) ? $semaine : null,
            'sites' => $this->entretien->visibleSites($user),
            'statuts' => StatutRendezVous::cases(),
            'types' => TypeIntervention::cases(),
            'canCreate' => EntretienAccess::canCreate($user),
        ]));
    }

    /**
     * GET /entretien/nouveau[?lead=<id>][&date=AAAA-MM-JJ]
     */
    public function create(Request $request): Response
    {
        $user = $this->user($request);
        $this->entretien->assertCanCreate($user);
        $prefill = [];
        $lead = null;

        $leadId = $request->query('lead');

        if (is_string($leadId) && preg_match('/^[0-9a-f-]{36}$/', $leadId) === 1) {
            ['values' => $prefill, 'lead' => $lead] = $this->entretien->prefillFromLead($user, $leadId);
        }

        $date = $request->query('date');

        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $prefill['dateSouhaitee'] = $date;
        }

        return $this->form($user, null, $prefill, $lead);
    }

    public function store(Request $request): Response
    {
        try {
            $id = $this->entretien->create($this->user($request), $request->all());
        } catch (ValidationException $exception) {
            $lead = $request->input('lead');

            return $this->backWithErrors('/entretien/nouveau' . (is_string($lead) && $lead !== '' ? '?lead=' . rawurlencode($lead) : ''), $request, $exception);
        }

        $this->session->flash('success', 'Rendez-vous créé.');

        return Response::redirect('/entretien/' . $id);
    }

    public function show(Request $request): Response
    {
        $user = $this->user($request);

        return $this->form($user, $this->entretien->findForUser($user, $request->uuidParam('id')), [], null);
    }

    public function update(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $statut = $this->entretien->update($this->user($request), $id, $request->all());
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/entretien/' . $id, $request, $exception);
        } catch (HttpException $exception) {
            if (in_array($exception->status, [403, 404], true)) {
                throw $exception;
            }
            $this->session->flash('error', $exception->getMessage());

            return Response::redirect('/entretien/' . $id);
        }

        $this->session->flash('success', $statut === null ? 'Rendez-vous enregistré.' : sprintf('Rendez-vous enregistré : %s.', mb_strtolower($statut->label())));

        return Response::redirect('/entretien/' . $id);
    }

    public function delete(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $rdv = $this->entretien->delete($this->user($request), $id);
        } catch (HttpException $exception) {
            if (in_array($exception->status, [403, 404], true)) {
                throw $exception;
            }
            $this->session->flash('error', $exception->getMessage());

            return Response::redirect('/entretien/' . $id);
        }

        $this->audit->record($this->user($request)->id, AuditAction::Suppression, 'rendez_vous', $id);

        $this->session->flash('success', sprintf('Rendez-vous de %s supprimé.', $rdv->nomComplet()));

        return Response::redirect('/entretien');
    }

    /**
     * @param array<string, string> $prefill
     */
    private function form(User $user, ?RendezVous $rdv, array $prefill, ?Lead $lead): Response
    {
        $state = $this->formState();
        $sites = $this->entretien->editableSites($user);
        $old = $state['old'];

        if ($old === null && $rdv === null) {
            // Un seul site possible : déjà choisi.
            $old = $prefill + (count($sites) === 1 ? ['site' => $sites[0]->id] : []);
        }

        return Response::html($this->view->render('Entretien::form', [
            'title' => $rdv === null ? 'Nouveau rendez-vous' : $rdv->nomComplet(),
            'rdv' => $rdv,
            'lead' => $lead,
            'sites' => $sites,
            'types' => TypeIntervention::cases(),
            'durees' => EntretienSchema::DUREES,
            'users' => $this->entretien->assignableUsers($user, $rdv?->siteId),
            'modeles' => $this->entretien->selectableModeles($user, $rdv?->siteId),
            'history' => $rdv === null ? [] : $this->entretien->historyFor($rdv),
            'canDelete' => $rdv !== null && EntretienAccess::canDelete($user, $rdv->siteId, $rdv->statut),
            'planning' => $this->planning,
            'old' => $old,
            'errors' => $state['errors'],
        ]));
    }

    /**
     * @return array{old: array<string, mixed>|null, errors: array<string, string>}
     */
    private function formState(): array
    {
        $state = $this->session->getFlash(self::FORM_STATE);

        if (!is_array($state)) {
            return ['old' => null, 'errors' => []];
        }

        /** @var array<string, mixed> $old */
        $old = is_array($state['old'] ?? null) ? $state['old'] : [];
        /** @var array<string, string> $errors */
        $errors = is_array($state['errors'] ?? null) ? $state['errors'] : [];

        return ['old' => $old, 'errors' => $errors];
    }

    private function backWithErrors(string $url, Request $request, ValidationException $exception): Response
    {
        $old = $request->all();
        unset($old['_csrf'], $old['transition']);

        $this->session->flash(self::FORM_STATE, ['old' => $old, 'errors' => $exception->errors]);
        $this->session->flash('error', 'Certaines informations sont invalides : corrige les champs signalés.');

        return Response::redirect($url);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->attribute('user');
    }
}
