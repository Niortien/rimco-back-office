<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Modules\Sites\Site;

/**
 * Catalogue en lecture pour les sites (header X-Site-Key). Voir CatalogueApiService pour le périmètre.
 */
final class CatalogueApiController
{
    public function __construct(private readonly CatalogueApiService $catalogue) {}

    /**
     * GET /api/v1/marques
     */
    public function marques(Request $request): Response
    {
        $marques = $this->catalogue->marques($this->site($request));

        return Response::json($marques, ['total' => count($marques)]);
    }

    /**
     * GET /api/v1/marques/{marque}/modeles[?categorie=SUV]
     */
    public function modeles(Request $request): Response
    {
        $result = $this->catalogue->modeles($this->site($request), $request->param('marque'), [
            'categorie' => $request->query('categorie'),
        ]);

        return Response::json($result['modeles'], ['total' => count($result['modeles']), 'marque' => $result['marque']]);
    }

    /**
     * GET /api/v1/marques/{marque}/modeles/{modele}
     */
    public function modele(Request $request): Response
    {
        return Response::json($this->catalogue->modele(
            $this->site($request),
            $request->param('marque'),
            $request->param('modele'),
        ));
    }

    private function site(Request $request): Site
    {
        /** @var Site */
        return $request->attribute('site');
    }
}
