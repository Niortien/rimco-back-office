<?php

declare(strict_types=1);

namespace App\Modules\Media;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\View\View;
use App\Modules\Sites\SiteRepository;
use App\Modules\Users\User;
use App\Shared\Enums\Permission;

/**
 * Médiathèque du back-office : tableau des images (TanStack) et envoi avec barre de progression.
 */
final class MediaController
{
    public function __construct(
        private readonly MediaService $media,
        private readonly SiteRepository $sites,
        private readonly View $view,
    ) {}

    /**
     * GET /medias : page HTML, ou JSON { data, meta } pour le tableau TanStack (header Accept: application/json).
     * La page HTML embarque la première page en JSON : le tableau s'affiche sans requête supplémentaire.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        $query = [];

        foreach (['site', 'q', 'page', 'limit', 'tri', 'ordre'] as $key) {
            $query[$key] = $request->query($key);
        }

        if ($request->expectsJson()) {
            $result = $this->media->listForUser($user, $query);

            // Même URL pour le HTML et le JSON : « Vary » évite que le navigateur ou un proxy les confonde en cache.
            return Response::json(
                array_map($this->media->presentRow(...), $result['items']),
                $result['pagination']->meta(),
            )->withHeader('Vary', 'Accept, X-Requested-With');
        }

        try {
            $result = $this->media->listForUser($user, $query);
        } catch (ValidationException) {
            return Response::redirect('/medias');
        }

        $rows = array_map($this->media->presentRow(...), $result['items']);

        return Response::html($this->view->render('Media::index', [
            'title' => 'Médiathèque',
            'rows' => $rows,
            'pagination' => $result['pagination'],
            'initialPage' => ['data' => $rows, 'meta' => $result['pagination']->meta()],
            'query' => array_filter($query, static fn(mixed $v): bool => is_string($v) && $v !== ''),
            'sites' => $this->sites->all($user->visibleSiteIds()),
            'sharedFilter' => MediaRepository::SHARED,
            'canUpload' => $user->role->canManageMedia(),
            'canShare' => $user->can(Permission::MediaShareGlobal),
        ]));
    }

    public function upload(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        $media = $this->media->upload($user, $request->file('fichier'), $request->all());

        return Response::json($this->media->present($media), [], 201);
    }
}
