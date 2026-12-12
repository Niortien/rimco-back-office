<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Modules\Sites\Site;

/**
 * Contenu en lecture pour les sites (header X-Site-Key). Voir ContenuApiService pour le périmètre.
 */
final class ContenuApiController
{
    public function __construct(private readonly ContenuApiService $contenu) {}

    /**
     * GET /api/v1/articles[?type=PROMOTION&page=1&limit=12]
     */
    public function articles(Request $request): Response
    {
        $result = $this->contenu->articles($this->site($request), [
            'type' => $request->query('type'),
            'page' => $request->query('page'),
            'limit' => $request->query('limit'),
        ]);

        return Response::json($result['items'], $result['pagination']->meta());
    }

    /**
     * GET /api/v1/articles/{slug}
     */
    public function article(Request $request): Response
    {
        return Response::json($this->contenu->article($this->site($request), $request->param('slug')));
    }

    /**
     * GET /api/v1/pages
     */
    public function pages(Request $request): Response
    {
        $pages = $this->contenu->pages($this->site($request));

        return Response::json($pages, ['total' => count($pages)]);
    }

    /**
     * GET /api/v1/pages/{slug}
     */
    public function page(Request $request): Response
    {
        return Response::json($this->contenu->page($this->site($request), $request->param('slug')));
    }

    private function site(Request $request): Site
    {
        /** @var Site */
        return $request->attribute('site');
    }
}
