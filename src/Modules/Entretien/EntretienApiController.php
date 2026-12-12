<?php

declare(strict_types=1);

namespace App\Modules\Entretien;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Modules\Sites\Site;
use App\Shared\Enums\TypeIntervention;
use App\Shared\Uuid;

/**
 * API des sites pour l'atelier : formulaire « Prendre rendez-vous » et liste des types d'intervention proposés.
 */
final class EntretienApiController
{
    public function __construct(private readonly EntretienService $entretien) {}

    /**
     * POST /api/v1/rendez-vous
     */
    public function store(Request $request): Response
    {
        /** @var Site $site */
        $site = $request->attribute('site');
        // Robot (champ piège rempli) : même réponse qu'un humain, avec un identifiant crédible jamais enregistré.
        $id = $this->entretien->createFromSite($site, $request->all()) ?? Uuid::v7();

        return Response::json(['id' => $id, 'recu' => true], [], 201);
    }

    /**
     * GET /api/v1/entretien/types : valeurs à proposer dans la liste « Type d'intervention » du formulaire.
     */
    public function types(): Response
    {
        $types = array_map(static fn(TypeIntervention $type): array => [
            'value' => $type->value,
            'label' => $type->label(),
            'dureeMinutes' => $type->dureeEstimee(),
        ], TypeIntervention::cases());

        return Response::json($types, ['total' => count($types)]);
    }
}
