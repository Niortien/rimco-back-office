<?php

declare(strict_types=1);

use App\Core\Routing\Router;
use App\Middleware\ApiKeyMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Modules\Catalogue\CatalogueApiController;
use App\Modules\Contenu\ContenuApiController;
use App\Modules\Contenu\ContenuSchema;
use App\Modules\Entretien\EntretienApiController;
use App\Modules\Leads\LeadApiController;
use App\Modules\Media\MediaApiController;
use App\Modules\Sites\SiteApiController;
use App\Shared\Slug;
use App\Shared\Uuid;

/*
 * API utilisée par les sites publics. Version dans l'URL : une évolution incompatible
 * se fait en /api/v2 sans casser les sites existants.
 * Authentification : header X-Site-Key (une clé par site).
 */
return static function (Router $router): void {
    $router->group('/api/v1', [ApiKeyMiddleware::class], static function (Router $api): void {
        $api->get('/site', [SiteApiController::class, 'show']);

        $api->post('/leads', [LeadApiController::class, 'store'], [
            RateLimitMiddleware::class . ':api_leads',
            RateLimitMiddleware::class . ':api_leads_site',
        ]);

        // Entretien : formulaire « Prendre rendez-vous » (mêmes protections que les demandes) et types d'intervention
        $api->post('/rendez-vous', [EntretienApiController::class, 'store'], [
            RateLimitMiddleware::class . ':api_rendez_vous',
            RateLimitMiddleware::class . ':api_rendez_vous_site',
        ]);
        $api->get('/entretien/types', [EntretienApiController::class, 'types']);

        $api->get('/medias/{id:' . Uuid::ROUTE . '}', [MediaApiController::class, 'show']);

        // Catalogue : marques liées au site, modèles publiés, versions actives (lecture seule)
        $api->get('/marques', [CatalogueApiController::class, 'marques']);
        $api->get('/marques/{marque:' . Slug::ROUTE . '}/modeles', [CatalogueApiController::class, 'modeles']);
        $api->get('/marques/{marque:' . Slug::ROUTE . '}/modeles/{modele:' . Slug::ROUTE . '}', [CatalogueApiController::class, 'modele']);

        // Contenu : articles en ligne (publiés, date atteinte, non expirés) et pages publiées du site (lecture seule)
        $api->get('/articles', [ContenuApiController::class, 'articles']);
        $api->get('/articles/{slug:' . ContenuSchema::SLUG_ROUTE . '}', [ContenuApiController::class, 'article']);
        $api->get('/pages', [ContenuApiController::class, 'pages']);
        $api->get('/pages/{slug:' . ContenuSchema::SLUG_ROUTE . '}', [ContenuApiController::class, 'page']);
    });
};
