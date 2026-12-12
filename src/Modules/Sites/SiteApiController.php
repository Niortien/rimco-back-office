<?php

declare(strict_types=1);

namespace App\Modules\Sites;

use App\Core\Http\Request;
use App\Core\Http\Response;

final class SiteApiController
{
    /**
     * GET /api/v1/site : informations du site appelant (permet aussi à un site de vérifier sa clé).
     */
    public function show(Request $request): Response
    {
        /** @var Site $site */
        $site = $request->attribute('site');

        return Response::json($site->toPublicArray());
    }
}
