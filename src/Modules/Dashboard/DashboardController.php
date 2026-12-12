<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\View\View;
use App\Modules\Users\User;

/**
 * Page d'accueil du back-office : « Tableau de bord ». Les chiffres sont limités aux sites de l'utilisateur.
 */
final class DashboardController
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly View $view,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        $week = $request->query('semaine');

        return Response::html($this->view->render('Dashboard::index', [
            'title' => 'Tableau de bord',
            'data' => $this->dashboard->build($user, is_string($week) ? $week : null),
        ]));
    }
}
