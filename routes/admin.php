<?php

declare(strict_types=1);

use App\Core\Routing\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\SessionMiddleware;
use App\Modules\ApiDocs\ApiDocsController;
use App\Modules\Catalogue\CatalogueController;
use App\Modules\Contenu\ContenuController;
use App\Modules\Dashboard\DashboardController;
use App\Modules\Entretien\EntretienController;
use App\Modules\Leads\LeadController;
use App\Modules\Media\MediaController;
use App\Modules\Users\AuthController;
use App\Shared\Uuid;

/*
 * Écrans du back-office. Ordre des middlewares : session → CSRF → authentification.
 */
return static function (Router $router): void {
    $router->group('', [SessionMiddleware::class, CsrfMiddleware::class], static function (Router $web): void {
        $web->get('/login', [AuthController::class, 'showLogin']);
        $web->post('/login', [AuthController::class, 'login'], [RateLimitMiddleware::class . ':login']);

        $web->group('', [AuthMiddleware::class], static function (Router $admin): void {
            $admin->get('/', [DashboardController::class, 'index']);
            $admin->post('/logout', [AuthController::class, 'logout']);

            $admin->get('/leads', [LeadController::class, 'index']);
            $admin->get('/leads/{id:' . Uuid::ROUTE . '}', [LeadController::class, 'show']);
            $admin->post('/leads/{id:' . Uuid::ROUTE . '}/statut', [LeadController::class, 'changeStatut']);

            $admin->get('/medias', [MediaController::class, 'index']);
            $admin->post('/medias', [MediaController::class, 'upload']);

            // Catalogue : lecture pour tous ; modèles et versions pour ADMIN/MANAGER ; marques pour ADMIN (vérifié par le service)
            $id = '{id:' . Uuid::ROUTE . '}';
            $media = '{media:' . Uuid::ROUTE . '}';
            $admin->get('/catalogue', [CatalogueController::class, 'index']);
            $admin->get('/catalogue/marques/nouvelle', [CatalogueController::class, 'newMarque']);
            $admin->post('/catalogue/marques', [CatalogueController::class, 'storeMarque']);
            $admin->get('/catalogue/marques/' . $id, [CatalogueController::class, 'editMarque']);
            $admin->post('/catalogue/marques/' . $id, [CatalogueController::class, 'updateMarque']);
            $admin->post('/catalogue/marques/' . $id . '/supprimer', [CatalogueController::class, 'deleteMarque']);
            $admin->get('/catalogue/modeles/nouveau', [CatalogueController::class, 'newModele']);
            $admin->post('/catalogue/modeles', [CatalogueController::class, 'storeModele']);
            $admin->get('/catalogue/modeles/' . $id, [CatalogueController::class, 'showModele']);
            $admin->post('/catalogue/modeles/' . $id, [CatalogueController::class, 'updateModele']);
            $admin->post('/catalogue/modeles/' . $id . '/statut', [CatalogueController::class, 'changeStatut']);
            $admin->post('/catalogue/modeles/' . $id . '/supprimer', [CatalogueController::class, 'deleteModele']);
            $admin->post('/catalogue/modeles/' . $id . '/galerie', [CatalogueController::class, 'addToGallery']);
            $admin->post('/catalogue/modeles/' . $id . '/galerie/' . $media . '/retirer', [CatalogueController::class, 'removeFromGallery']);
            $admin->post('/catalogue/modeles/' . $id . '/galerie/' . $media . '/deplacer', [CatalogueController::class, 'moveInGallery']);
            $admin->post('/catalogue/modeles/' . $id . '/versions', [CatalogueController::class, 'storeVersion']);
            $admin->get('/catalogue/versions/' . $id, [CatalogueController::class, 'editVersion']);
            $admin->post('/catalogue/versions/' . $id, [CatalogueController::class, 'updateVersion']);
            $admin->post('/catalogue/versions/' . $id . '/supprimer', [CatalogueController::class, 'deleteVersion']);

            // Contenu (articles, pages) : lecture pour tous ; écriture pour ADMIN/MANAGER sur leurs sites (vérifié par le service)
            $admin->get('/contenu', [ContenuController::class, 'index']);
            $admin->post('/contenu/apercu', [ContenuController::class, 'apercu']);
            $admin->get('/contenu/articles/nouveau', [ContenuController::class, 'newArticle']);
            $admin->post('/contenu/articles', [ContenuController::class, 'storeArticle']);
            $admin->get('/contenu/articles/' . $id, [ContenuController::class, 'showArticle']);
            $admin->post('/contenu/articles/' . $id, [ContenuController::class, 'updateArticle']);
            $admin->post('/contenu/articles/' . $id . '/statut', [ContenuController::class, 'changeArticleStatut']);
            $admin->post('/contenu/articles/' . $id . '/supprimer', [ContenuController::class, 'deleteArticle']);
            $admin->post('/contenu/articles/' . $id . '/dupliquer', [ContenuController::class, 'duplicateArticle']);
            $admin->get('/contenu/pages', [ContenuController::class, 'pages']);
            $admin->get('/contenu/pages/nouvelle', [ContenuController::class, 'newPage']);
            $admin->post('/contenu/pages', [ContenuController::class, 'storePage']);
            $admin->get('/contenu/pages/' . $id, [ContenuController::class, 'showPage']);
            $admin->post('/contenu/pages/' . $id, [ContenuController::class, 'updatePage']);
            $admin->post('/contenu/pages/' . $id . '/statut', [ContenuController::class, 'changePageStatut']);
            $admin->post('/contenu/pages/' . $id . '/supprimer', [ContenuController::class, 'deletePage']);

            // Entretien (rendez-vous d'atelier) : tous les rôles sur leurs sites ; suppression d'un RDV annulé par un ADMIN (vérifié par le service)
            $admin->get('/entretien', [EntretienController::class, 'index']);
            $admin->get('/entretien/nouveau', [EntretienController::class, 'create']);
            $admin->post('/entretien', [EntretienController::class, 'store']);
            $admin->get('/entretien/' . $id, [EntretienController::class, 'show']);
            $admin->post('/entretien/' . $id, [EntretienController::class, 'update']);
            $admin->post('/entretien/' . $id . '/supprimer', [EntretienController::class, 'delete']);

            $admin->get('/api-docs', [ApiDocsController::class, 'show']);
            $admin->get('/api-docs/openapi.json', [ApiDocsController::class, 'spec']);
        });
    });
};
