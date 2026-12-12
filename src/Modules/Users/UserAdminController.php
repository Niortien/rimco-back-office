<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Modules\Audit\AuditRepository;
use App\Modules\Sites\SiteRepository;
use App\Shared\Enums\Role;

/**
 * Écrans « Utilisateurs » (Super Admin : permission users.manage sur la route ET dans UserAdminService).
 * Les liens d'invitation / de réinitialisation sont affichés une seule fois, dans la réponse (jamais en session).
 */
final class UserAdminController
{
    public function __construct(
        private readonly UserAdminService $admin,
        private readonly SiteRepository $sites,
        private readonly AuditRepository $audit,
        private readonly Session $session,
        private readonly View $view,
    ) {}

    public function index(Request $request): Response
    {
        return Response::html($this->view->render('Users::admin/index', [
            'title' => 'Utilisateurs',
            'users' => $this->admin->list($this->user($request)),
        ]));
    }

    public function create(Request $request): Response
    {
        $this->admin->list($this->user($request));

        return $this->inviteForm([], []);
    }

    public function store(Request $request): Response
    {
        $actor = $this->user($request);
        $input = $request->all();

        try {
            $result = $this->admin->invite($actor, $input);
        } catch (ValidationException $exception) {
            return $this->inviteForm($input, $exception->errors, 422);
        }

        return $this->linkPage($request, $result['id'], TokenType::Invitation, $result['token'], 'Invitation créée');
    }

    public function show(Request $request): Response
    {
        $actor = $this->user($request);
        $target = $this->admin->find($actor, $request->uuidParam('id'));

        return Response::html($this->view->render('Users::admin/show', [
            'title' => $target->nom,
            'target' => $target,
            'isSelf' => $target->id === $actor->id,
            'roles' => Role::cases(),
            'sites' => $this->sites->all(),
            'history' => $this->audit->forResource('user', $target->id, 30),
        ]));
    }

    public function changeRole(Request $request): Response
    {
        $id = $request->uuidParam('id');

        return $this->confirmed($request, $id, function () use ($request, $id): string {
            $this->admin->changeRole($this->user($request), $id, $request->input('role'));

            return 'Rôle modifié. Il s\'applique dès la prochaine page ouverte par la personne.';
        });
    }

    public function changeSites(Request $request): Response
    {
        $id = $request->uuidParam('id');

        return $this->confirmed($request, $id, function () use ($request, $id): string {
            $sites = $request->input('sites', []);
            $this->admin->changeSites($this->user($request), $id, is_array($sites) ? array_values($sites) : []);

            return 'Sites attribués mis à jour.';
        });
    }

    public function activate(Request $request): Response
    {
        $id = $request->uuidParam('id');

        return $this->confirmed($request, $id, function () use ($request, $id): string {
            $this->admin->setActive($this->user($request), $id, true);

            return 'Compte réactivé.';
        });
    }

    public function deactivate(Request $request): Response
    {
        $id = $request->uuidParam('id');

        return $this->confirmed($request, $id, function () use ($request, $id): string {
            $this->admin->setActive($this->user($request), $id, false);

            return 'Compte désactivé : ses sessions sont fermées et il ne peut plus se connecter.';
        });
    }

    public function resetMfa(Request $request): Response
    {
        $id = $request->uuidParam('id');

        return $this->confirmed($request, $id, function () use ($request, $id): string {
            $this->admin->resetMfa($this->user($request), $id);

            return 'Double authentification retirée. La personne devra la reconfigurer si son rôle l\'exige.';
        });
    }

    public function resetLink(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $token = $this->admin->createResetLink($this->user($request), $id);
        } catch (HttpException $exception) {
            return $this->back($id, $exception);
        }

        return $this->linkPage($request, $id, TokenType::Reinitialisation, $token, 'Lien de réinitialisation créé');
    }

    public function reinvite(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $token = $this->admin->reinvite($this->user($request), $id);
        } catch (HttpException $exception) {
            return $this->back($id, $exception);
        }

        return $this->linkPage($request, $id, TokenType::Invitation, $token, 'Nouveau lien d\'invitation');
    }

    // ---- Outils ----------------------------------------------------------------------------------------------------

    /**
     * Les actions sensibles exigent la case « Je confirme » (en plus de la boîte de dialogue côté navigateur).
     *
     * @param callable(): string $action retourne le message de succès
     */
    private function confirmed(Request $request, string $id, callable $action): Response
    {
        if ($request->input('confirmer') !== '1') {
            $this->session->flash('error', 'Coche « Je confirme » pour valider ce changement.');

            return Response::redirect('/utilisateurs/' . $id);
        }

        try {
            $this->session->flash('success', $action());
        } catch (HttpException $exception) {
            return $this->back($id, $exception);
        }

        return Response::redirect('/utilisateurs/' . $id);
    }

    private function back(string $id, HttpException $exception): Response
    {
        if ($exception->status === 404) {
            throw $exception;
        }

        $message = $exception instanceof ValidationException ? implode(' ', $exception->errors) : $exception->getMessage();
        $this->session->flash('error', $message);

        return Response::redirect('/utilisateurs/' . $id);
    }

    /**
     * @param array<string, mixed>  $old
     * @param array<string, string> $errors
     */
    private function inviteForm(array $old, array $errors, int $status = 200): Response
    {
        return Response::html($this->view->render('Users::admin/invite', [
            'title' => 'Inviter un utilisateur',
            'roles' => Role::cases(),
            'sites' => $this->sites->all(),
            'old' => $old,
            'errors' => $errors,
        ]), $status);
    }

    private function linkPage(Request $request, string $id, TokenType $type, string $token, string $title): Response
    {
        $scheme = $request->isSecure() ? 'https' : 'http';
        $host = $request->header('Host') ?? 'localhost';

        return Response::html($this->view->render('Users::admin/link', [
            'title' => $title,
            'target' => $this->admin->find($this->user($request), $id),
            'type' => $type,
            'link' => $scheme . '://' . $host . $type->path() . $token,
            'hours' => intdiv($type->ttl(), 3600),
        ]))->withHeader('Cache-Control', 'no-store');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->attribute('user');
    }
}
