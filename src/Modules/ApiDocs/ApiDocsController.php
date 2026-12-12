<?php

declare(strict_types=1);

namespace App\Modules\ApiDocs;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\View\View;
use App\Modules\Users\User;
use App\Shared\Enums\Permission;
use RuntimeException;

/**
 * Documentation interactive de l'API (Swagger UI), lue depuis docs/openapi.json.
 * Réservée aux administrateurs : elle décrit le fonctionnement interne de la plateforme.
 */
final class ApiDocsController
{
    public function __construct(
        private readonly View $view,
        private readonly string $specFile,
    ) {}

    public function show(Request $request): Response
    {
        $this->authorize($request);

        return Response::html($this->view->render('ApiDocs::index', ['title' => 'Documentation de l\'API']));
    }

    /**
     * GET /api-docs/openapi.json : la spécification brute (aussi utilisable par Postman, Insomnia, générateurs de clients…).
     */
    public function spec(Request $request): Response
    {
        $this->authorize($request);

        $json = file_get_contents($this->specFile);

        if ($json === false) {
            throw new RuntimeException('Spécification OpenAPI introuvable : ' . $this->specFile);
        }

        return new Response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }

    private function authorize(Request $request): void
    {
        /** @var User $user */
        $user = $request->attribute('user');

        if (!$user->can(Permission::ApiDocsRead)) {
            throw HttpException::forbidden('La documentation de l\'API est réservée aux administrateurs.');
        }
    }
}
