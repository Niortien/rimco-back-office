<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\View\View;
use App\Modules\Users\User;

/**
 * Notifications de l'utilisateur connecté (chacun ne voit que les siennes).
 */
final class NotificationController
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly View $view,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Response::html($this->view->render('Notifications::index', [
            'title' => 'Notifications',
            'notifications' => $this->notifications->latest($user->id),
        ]));
    }

    public function markAllRead(Request $request): Response
    {
        $this->notifications->markAllRead($this->user($request)->id);

        return Response::redirect('/notifications');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->attribute('user');
    }
}
