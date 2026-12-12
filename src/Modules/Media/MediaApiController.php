<?php

declare(strict_types=1);

namespace App\Modules\Media;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Modules\Sites\Site;

final class MediaApiController
{
    public function __construct(private readonly MediaService $media) {}

    /**
     * GET /api/v1/medias/{id} : une image prête à afficher (src, srcset, dimensions, aperçu flou).
     */
    public function show(Request $request): Response
    {
        /** @var Site $site */
        $site = $request->attribute('site');
        $media = $this->media->findForSite($site, $request->uuidParam('id'));

        return Response::json($this->media->present($media));
    }
}
