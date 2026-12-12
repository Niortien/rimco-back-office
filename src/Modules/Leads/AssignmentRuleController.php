<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Modules\Sites\SiteRepository;
use App\Modules\Users\User;
use App\Shared\Enums\TypeLead;

/**
 * Écran « Attribution automatique » : règles par site, type et agence (Super Admin).
 */
final class AssignmentRuleController
{
    public function __construct(
        private readonly AssignmentService $assignment,
        private readonly SiteRepository $sites,
        private readonly Session $session,
        private readonly View $view,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Response::html($this->view->render('Leads::rules', [
            'title' => 'Attribution automatique',
            'rules' => $this->assignment->list($user),
            'sites' => $this->sites->all($user->visibleSiteIds()),
            'commercials' => $this->assignment->commercials($user),
            'types' => TypeLead::cases(),
            'modes' => ModeAttribution::cases(),
        ]));
    }

    public function store(Request $request): Response
    {
        try {
            $this->assignment->create($this->user($request), $request->all());
            $this->session->flash('success', 'Règle ajoutée.');
        } catch (ValidationException $exception) {
            $this->session->flash('error', implode(' ', $exception->errors));
        }

        return Response::redirect('/leads/regles');
    }

    public function toggle(Request $request): Response
    {
        $this->assignment->toggle($this->user($request), $request->uuidParam('id'));
        $this->session->flash('success', 'Règle mise à jour.');

        return Response::redirect('/leads/regles');
    }

    public function destroy(Request $request): Response
    {
        if ($request->input('confirmer') !== '1') {
            $this->session->flash('error', 'Coche « Confirmer » pour supprimer la règle.');

            return Response::redirect('/leads/regles');
        }

        $this->assignment->delete($this->user($request), $request->uuidParam('id'));
        $this->session->flash('success', 'Règle supprimée.');

        return Response::redirect('/leads/regles');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->attribute('user');
    }
}
