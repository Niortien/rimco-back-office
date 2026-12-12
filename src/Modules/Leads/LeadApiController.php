<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Modules\Sites\Site;
use App\Shared\Uuid;

/**
 * Point d'entrée des formulaires de tous les sites : POST /api/v1/leads.
 */
final class LeadApiController
{
    public function __construct(private readonly LeadService $leads) {}

    public function store(Request $request): Response
    {
        /** @var Site $site */
        $site = $request->attribute('site');
        // Un robot (champ piège rempli) reçoit exactement la même forme de réponse qu'un humain,
        // avec un identifiant crédible mais jamais enregistré : il ne sait pas qu'il a été filtré.
        $id = $this->leads->createFromSite($site, $request->all()) ?? Uuid::v7();

        return Response::json(['id' => $id, 'recu' => true], [], 201);
    }
}
