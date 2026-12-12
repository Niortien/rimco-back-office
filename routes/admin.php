<?php

declare(strict_types=1);

use App\Core\Routing\Router;
use App\Middleware\AuditContextMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\CanMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\SessionMiddleware;
use App\Modules\ApiDocs\ApiDocsController;
use App\Modules\Audit\AuditController;
use App\Modules\Catalogue\CatalogueController;
use App\Modules\Contenu\ContenuController;
use App\Modules\Dashboard\DashboardController;
use App\Modules\Entretien\EntretienController;
use App\Modules\Leads\AssignmentRuleController;
use App\Modules\Leads\LeadController;
use App\Modules\Media\MediaController;
use App\Modules\Notifications\NotificationController;
use App\Modules\Users\AccountController;
use App\Modules\Users\AuthController;
use App\Modules\Users\InvitationController;
use App\Modules\Users\UserAdminController;
use App\Shared\Uuid;

/*
 * Écrans du back-office. Ordre des middlewares : contexte d'audit → session → CSRF → authentification → permission.
 * CanMiddleware vérifie la permission côté serveur avant le contrôleur ; les services la revérifient (défense en profondeur).
 */
$can = static fn(string ...$permissions): string => CanMiddleware::class . ':' . implode(',', $permissions);

return static function (Router $router) use ($can): void {
    $router->group('', [AuditContextMiddleware::class, SessionMiddleware::class, CsrfMiddleware::class], static function (Router $web) use ($can): void {
        $token = '{token:[a-fA-F0-9]{64}}';
        $web->get('/login', [AuthController::class, 'showLogin']);
        $web->post('/login', [AuthController::class, 'login'], [RateLimitMiddleware::class . ':login']);
        $web->get('/login/mfa', [AuthController::class, 'showMfa']);
        $web->post('/login/mfa', [AuthController::class, 'verifyMfa'], [RateLimitMiddleware::class . ':login']);

        // Liens à usage unique (invitation, réinitialisation) : le jeton passe en session puis disparaît de l'adresse
        $web->get('/invitation/' . $token, [InvitationController::class, 'captureInvitation'], [RateLimitMiddleware::class . ':login']);
        $web->get('/invitation', [InvitationController::class, 'showInvitation']);
        $web->post('/invitation', [InvitationController::class, 'acceptInvitation'], [RateLimitMiddleware::class . ':login']);
        $web->get('/reinitialisation/' . $token, [InvitationController::class, 'captureReset'], [RateLimitMiddleware::class . ':login']);
        $web->get('/mot-de-passe/nouveau', [InvitationController::class, 'showReset']);
        $web->post('/mot-de-passe/nouveau', [InvitationController::class, 'acceptReset'], [RateLimitMiddleware::class . ':login']);

        $web->group('', [AuthMiddleware::class], static function (Router $admin) use ($can): void {
            $admin->get('/', [DashboardController::class, 'index']);
            $admin->post('/logout', [AuthController::class, 'logout']);

            // Mon compte (accessible à tous ; /compte/mfa reste ouvert tant que la double authentification obligatoire manque)
            $admin->get('/compte', [AccountController::class, 'show']);
            $admin->post('/compte/mot-de-passe', [AccountController::class, 'changePassword'], [RateLimitMiddleware::class . ':login']);
            $admin->get('/compte/mfa', [AccountController::class, 'showMfa']);
            $admin->post('/compte/mfa', [AccountController::class, 'confirmMfa'], [RateLimitMiddleware::class . ':login']);

            // Demandes : coordonnées des prospects, réservées aux rôles qui les traitent
            $leads = $can('leads.read_all', 'leads.read_assigned');
            $admin->get('/leads', [LeadController::class, 'index'], [$leads]);
            $admin->get('/leads/{id:' . Uuid::ROUTE . '}', [LeadController::class, 'show'], [$leads]);
            $admin->post('/leads/{id:' . Uuid::ROUTE . '}/statut', [LeadController::class, 'changeStatut'], [$can('leads.update')]);
            $admin->post('/leads/{id:' . Uuid::ROUTE . '}/contact', [LeadController::class, 'addActivity'], [$can('leads.update')]);
            $admin->post('/leads/{id:' . Uuid::ROUTE . '}/essai', [LeadController::class, 'updateTestDrive'], [$can('leads.update')]);
            $admin->post('/leads/{id:' . Uuid::ROUTE . '}/attribution', [LeadController::class, 'assign'], [$can('leads.assign')]);
            $admin->post('/leads/export', [LeadController::class, 'export'], [$can('leads.export')]);
            $admin->get('/leads/regles', [AssignmentRuleController::class, 'index'], [$can('leads.assign')]);
            $admin->post('/leads/regles', [AssignmentRuleController::class, 'store'], [$can('leads.assign')]);
            $admin->post('/leads/regles/{id:' . Uuid::ROUTE . '}/basculer', [AssignmentRuleController::class, 'toggle'], [$can('leads.assign')]);
            $admin->post('/leads/regles/{id:' . Uuid::ROUTE . '}/supprimer', [AssignmentRuleController::class, 'destroy'], [$can('leads.assign')]);

            // Notifications : chacun les siennes
            $admin->get('/notifications', [NotificationController::class, 'index']);
            $admin->post('/notifications/lues', [NotificationController::class, 'markAllRead']);

            $admin->get('/medias', [MediaController::class, 'index'], [$can('media.manage')]);
            $admin->post('/medias', [MediaController::class, 'upload'], [$can('media.manage')]);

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

            // Entretien (rendez-vous d'atelier, coordonnées de clients) : Commercial et Super Admin sur leurs sites ;
            // suppression d'un RDV annulé par un Super Admin (vérifié par le service)
            $atelier = $can('entretien.manage');
            $admin->get('/entretien', [EntretienController::class, 'index'], [$atelier]);
            $admin->get('/entretien/nouveau', [EntretienController::class, 'create'], [$atelier]);
            $admin->post('/entretien', [EntretienController::class, 'store'], [$atelier]);
            $admin->get('/entretien/' . $id, [EntretienController::class, 'show'], [$atelier]);
            $admin->post('/entretien/' . $id, [EntretienController::class, 'update'], [$atelier]);
            $admin->post('/entretien/' . $id . '/supprimer', [EntretienController::class, 'delete'], [$can('entretien.delete')]);

            // Utilisateurs (Super Admin)
            $users = $can('users.manage');
            $admin->get('/utilisateurs', [UserAdminController::class, 'index'], [$users]);
            $admin->get('/utilisateurs/inviter', [UserAdminController::class, 'create'], [$users]);
            $admin->post('/utilisateurs', [UserAdminController::class, 'store'], [$users]);
            $admin->get('/utilisateurs/' . $id, [UserAdminController::class, 'show'], [$users]);
            $admin->post('/utilisateurs/' . $id . '/role', [UserAdminController::class, 'changeRole'], [$users]);
            $admin->post('/utilisateurs/' . $id . '/sites', [UserAdminController::class, 'changeSites'], [$users]);
            $admin->post('/utilisateurs/' . $id . '/activer', [UserAdminController::class, 'activate'], [$users]);
            $admin->post('/utilisateurs/' . $id . '/desactiver', [UserAdminController::class, 'deactivate'], [$users]);
            $admin->post('/utilisateurs/' . $id . '/reinitialisation', [UserAdminController::class, 'resetLink'], [$users]);
            $admin->post('/utilisateurs/' . $id . '/invitation', [UserAdminController::class, 'reinvite'], [$users]);
            $admin->post('/utilisateurs/' . $id . '/mfa/reinitialiser', [UserAdminController::class, 'resetMfa'], [$users]);

            $admin->get('/audit', [AuditController::class, 'index'], [$can('audit.read')]);

            $admin->get('/api-docs', [ApiDocsController::class, 'show'], [$can('api_docs.read')]);
            $admin->get('/api-docs/openapi.json', [ApiDocsController::class, 'spec'], [$can('api_docs.read')]);
        });
    });
};
