<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Media\Media;
use App\Modules\Sites\Site;
use App\Modules\Users\User;
use App\Shared\Enums\EtatArticle;
use App\Shared\Enums\StatutPublication;
use App\Shared\Enums\TypeArticle;

/**
 * Écrans du contenu : tableau des articles (/contenu), tableau des pages (/contenu/pages), formulaires,
 * publication / planification / archivage, duplication d'un article vers un autre site, aperçu du Markdown.
 *
 * Formulaires refusés : valeurs et erreurs gardées en session (« contenu_form ») et réaffichées après la redirection.
 */
final class ContenuController
{
    private const string FORM_STATE = 'contenu_form';

    public function __construct(
        private readonly ContenuService $contenu,
        private readonly Session $session,
        private readonly View $view,
        private readonly AuditLog $audit,
    ) {}

    // ---- Listes ------------------------------------------------------------------------------------------------------

    /**
     * GET /contenu : tableau des articles (HTML), ou JSON { data, meta } pour le tableau TanStack.
     */
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $query = $this->query($request, ['site', 'type', 'statut', 'q', 'page', 'limit', 'tri', 'ordre']);
        $now = $this->contenu->now();

        if ($request->expectsJson()) {
            $result = $this->contenu->listArticles($user, $query);

            return Response::json(
                array_map(static fn(Article $article): array => $article->toListArray($now), $result['items']),
                $result['pagination']->meta(),
            )->withHeader('Vary', 'Accept, X-Requested-With');
        }

        try {
            $result = $this->contenu->listArticles($user, $query);
        } catch (ValidationException) {
            return Response::redirect('/contenu');
        }

        return Response::html($this->view->render('Contenu::index', [
            'title' => 'Contenu · Articles',
            'articles' => $result['items'],
            'pagination' => $result['pagination'],
            'now' => $now,
            'initialPage' => [
                'data' => array_map(static fn(Article $article): array => $article->toListArray($now), $result['items']),
                'meta' => $result['pagination']->meta(),
            ],
            'query' => $this->activeFilters($query),
            'sites' => $this->contenu->visibleSites($user),
            'types' => TypeArticle::cases(),
            'statuts' => StatutPublication::cases(),
            'canCreate' => ContenuAccess::canCreate($user),
        ]));
    }

    /**
     * GET /contenu/pages : tableau des pages (HTML ou JSON).
     */
    public function pages(Request $request): Response
    {
        $user = $this->user($request);
        $query = $this->query($request, ['site', 'statut', 'q', 'page', 'limit', 'tri', 'ordre']);

        if ($request->expectsJson()) {
            $result = $this->contenu->listPages($user, $query);

            return Response::json(
                array_map(static fn(Page $page): array => $page->toListArray(), $result['items']),
                $result['pagination']->meta(),
            )->withHeader('Vary', 'Accept, X-Requested-With');
        }

        try {
            $result = $this->contenu->listPages($user, $query);
        } catch (ValidationException) {
            return Response::redirect('/contenu/pages');
        }

        return Response::html($this->view->render('Contenu::pages', [
            'title' => 'Contenu · Pages',
            'pages' => $result['items'],
            'pagination' => $result['pagination'],
            'initialPage' => [
                'data' => array_map(static fn(Page $page): array => $page->toListArray(), $result['items']),
                'meta' => $result['pagination']->meta(),
            ],
            'query' => $this->activeFilters($query),
            'sites' => $this->contenu->visibleSites($user),
            'statuts' => StatutPublication::cases(),
            'canCreate' => ContenuAccess::canCreate($user),
        ]));
    }

    // ---- Articles ----------------------------------------------------------------------------------------------------

    public function newArticle(Request $request): Response
    {
        $user = $this->user($request);
        $this->contenu->assertCanCreate($user);

        return $this->articleForm($user, null, $request->query('site'));
    }

    public function storeArticle(Request $request): Response
    {
        $input = $request->all();

        try {
            $id = $this->contenu->createArticle($this->user($request), $input, ($input['publier'] ?? '') === '1');
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/contenu/articles/nouveau', 'article', $request, $exception);
        }

        $this->session->flash('success', ($input['publier'] ?? '') === '1' ? 'Article créé et publié.' : 'Article créé en brouillon : relis-le, puis publie-le.');

        return Response::redirect('/contenu/articles/' . $id);
    }

    public function showArticle(Request $request): Response
    {
        $user = $this->user($request);

        return $this->articleForm($user, $this->contenu->findArticleForUser($user, $request->uuidParam('id')), null);
    }

    public function updateArticle(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $this->contenu->updateArticle($this->user($request), $id, $request->all());
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/contenu/articles/' . $id, 'article', $request, $exception);
        }

        $this->session->flash('success', 'Article enregistré.');

        return Response::redirect('/contenu/articles/' . $id);
    }

    public function changeArticleStatut(Request $request): Response
    {
        $user = $this->user($request);
        $id = $request->uuidParam('id');

        try {
            $etat = $this->contenu->changeArticleStatut($user, $id, $request->all());
        } catch (HttpException $exception) {
            return $this->backWithMessage('/contenu/articles/' . $id, $exception);
        }

        $this->audit->record($user->id, AuditAction::PublicationModifiee, 'article', $id, contexte: ['etat' => $etat->value]);

        $article = $this->contenu->findArticleForUser($user, $id);
        $this->session->flash('success', match ($etat) {
            EtatArticle::EnLigne => sprintf('Article publié : il est en ligne sur %s.', $article->siteNom),
            EtatArticle::Planifie => sprintf('Article planifié : il sera en ligne sur %s le %s.', $article->siteNom, format_datetime($article->publieLe)),
            EtatArticle::Expire => 'Article publié, mais sa date de fin est passée : il reste invisible sur le site.',
            EtatArticle::Brouillon => 'Article repassé en brouillon : il n\'est plus visible sur le site.',
            EtatArticle::Archive => 'Article archivé : il n\'est plus visible sur le site.',
        });

        return Response::redirect('/contenu/articles/' . $id);
    }

    public function deleteArticle(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $article = $this->contenu->deleteArticle($this->user($request), $id);
        } catch (HttpException $exception) {
            return $this->backWithMessage('/contenu/articles/' . $id, $exception);
        }

        $this->audit->record($this->user($request)->id, AuditAction::Suppression, 'article', $id, contexte: ['titre' => $article->titre]);

        $this->session->flash('success', sprintf('Brouillon « %s » supprimé.', $article->titre));

        return Response::redirect('/contenu');
    }

    public function duplicateArticle(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $copyId = $this->contenu->duplicateArticle($this->user($request), $id, $request->all());
        } catch (HttpException $exception) {
            return $this->backWithMessage('/contenu/articles/' . $id, $exception);
        }

        $this->session->flash('success', 'Copie créée en brouillon : vérifie-la avant de la publier.');

        return Response::redirect('/contenu/articles/' . $copyId);
    }

    // ---- Pages -------------------------------------------------------------------------------------------------------

    public function newPage(Request $request): Response
    {
        $user = $this->user($request);
        $this->contenu->assertCanCreate($user);

        return $this->pageForm($user, null, $request->query('site'));
    }

    public function storePage(Request $request): Response
    {
        $input = $request->all();

        try {
            $id = $this->contenu->createPage($this->user($request), $input, ($input['publier'] ?? '') === '1');
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/contenu/pages/nouvelle', 'page', $request, $exception);
        }

        $this->session->flash('success', ($input['publier'] ?? '') === '1' ? 'Page créée et publiée.' : 'Page créée en brouillon.');

        return Response::redirect('/contenu/pages/' . $id);
    }

    public function showPage(Request $request): Response
    {
        $user = $this->user($request);

        return $this->pageForm($user, $this->contenu->findPageForUser($user, $request->uuidParam('id')), null);
    }

    public function updatePage(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $this->contenu->updatePage($this->user($request), $id, $request->all());
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/contenu/pages/' . $id, 'page', $request, $exception);
        }

        $this->session->flash('success', 'Page enregistrée.');

        return Response::redirect('/contenu/pages/' . $id);
    }

    public function changePageStatut(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $statut = $this->contenu->changePageStatut($this->user($request), $id, $request->all());
        } catch (HttpException $exception) {
            return $this->backWithMessage('/contenu/pages/' . $id, $exception);
        }

        $this->audit->record($this->user($request)->id, AuditAction::PublicationModifiee, 'page', $id, contexte: ['statut' => $statut->value]);

        $this->session->flash('success', match ($statut) {
            StatutPublication::Publie => 'Page publiée : elle est en ligne.',
            StatutPublication::Brouillon => 'Page repassée en brouillon : elle n\'est plus visible sur le site.',
            StatutPublication::Archive => 'Page archivée : elle n\'est plus visible sur le site.',
        });

        return Response::redirect('/contenu/pages/' . $id);
    }

    public function deletePage(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $page = $this->contenu->deletePage($this->user($request), $id);
        } catch (HttpException $exception) {
            return $this->backWithMessage('/contenu/pages/' . $id, $exception);
        }

        $this->audit->record($this->user($request)->id, AuditAction::Suppression, 'page', $id, contexte: ['titre' => $page->titre]);

        $this->session->flash('success', sprintf('Brouillon « %s » supprimé.', $page->titre));

        return Response::redirect('/contenu/pages');
    }

    /**
     * POST /contenu/apercu (JSON) : HTML sûr produit à partir du Markdown saisi, pour l'aperçu du formulaire.
     */
    public function apercu(Request $request): Response
    {
        return Response::json(['html' => $this->contenu->apercu($request->all())]);
    }

    // ---- Formulaires -------------------------------------------------------------------------------------------------

    private function articleForm(User $user, ?Article $article, mixed $siteQuery): Response
    {
        $state = $this->formState('article');
        $canEdit = $article === null || ContenuAccess::canEdit($user, $article->siteId);
        $image = $article !== null ? $this->contenu->imageOf($article->imageMediaId) : null;
        $editableSites = $this->contenu->editableSites($user);
        $now = $this->contenu->now();

        return Response::html($this->view->render('Contenu::article-form', [
            'title' => $article === null ? 'Nouvel article' : $article->titre,
            'article' => $article,
            'canEdit' => $canEdit,
            'etat' => $article?->etat($now),
            'sites' => $editableSites,
            'siteId' => $this->preselectedSite($state['old']['site'] ?? $siteQuery, $editableSites),
            'types' => TypeArticle::cases(),
            'images' => $canEdit ? $this->presentImages($this->contenu->selectableImages($user, $article?->siteId)) : [],
            'image' => $image === null ? null : $this->contenu->presentImage($image),
            'modeles' => $canEdit ? $this->contenu->selectableModeles($user, $article?->siteId) : [],
            'apercu' => Markdown::toHtml($article?->corps),
            'old' => $state['old'],
            'errors' => $state['errors'],
        ]));
    }

    private function pageForm(User $user, ?Page $page, mixed $siteQuery): Response
    {
        $state = $this->formState('page');
        $canEdit = $page === null || ContenuAccess::canEdit($user, $page->siteId);
        $image = $page !== null ? $this->contenu->imageOf($page->imageMediaId) : null;
        $editableSites = $this->contenu->editableSites($user);

        return Response::html($this->view->render('Contenu::page-form', [
            'title' => $page === null ? 'Nouvelle page' : $page->titre,
            'page' => $page,
            'canEdit' => $canEdit,
            'sites' => $editableSites,
            'siteId' => $this->preselectedSite($state['old']['site'] ?? $siteQuery, $editableSites),
            'images' => $canEdit ? $this->presentImages($this->contenu->selectableImages($user, $page?->siteId)) : [],
            'image' => $image === null ? null : $this->contenu->presentImage($image),
            'apercu' => Markdown::toHtml($page?->corps),
            'old' => $state['old'],
            'errors' => $state['errors'],
        ]));
    }

    /**
     * @param list<Site> $sites
     */
    private function preselectedSite(mixed $value, array $sites): string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        // Un seul site possible (responsable d'un site) : déjà choisi.
        return count($sites) === 1 ? $sites[0]->id : '';
    }

    /**
     * @param list<Media> $images
     *
     * @return list<array<string, mixed>>
     */
    private function presentImages(array $images): array
    {
        return array_map($this->contenu->presentImage(...), $images);
    }

    // ---- Outils ------------------------------------------------------------------------------------------------------

    /**
     * @param list<string> $keys
     *
     * @return array<string, mixed>
     */
    private function query(Request $request, array $keys): array
    {
        $query = [];

        foreach ($keys as $key) {
            $query[$key] = $request->query($key);
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array<string, string>
     */
    private function activeFilters(array $query): array
    {
        /** @var array<string, string> */
        return array_filter($query, static fn(mixed $v): bool => is_string($v) && $v !== '');
    }

    /**
     * Valeurs saisies et erreurs d'un formulaire refusé (une seule lecture : message flash).
     *
     * @return array{old: array<string, mixed>|null, errors: array<string, string>}
     */
    private function formState(string $form): array
    {
        $state = $this->session->getFlash(self::FORM_STATE);

        if (!is_array($state) || ($state['form'] ?? null) !== $form) {
            return ['old' => null, 'errors' => []];
        }

        /** @var array<string, mixed> $old */
        $old = is_array($state['old'] ?? null) ? $state['old'] : [];
        /** @var array<string, string> $errors */
        $errors = is_array($state['errors'] ?? null) ? $state['errors'] : [];

        return ['old' => $old, 'errors' => $errors];
    }

    private function backWithErrors(string $url, string $form, Request $request, ValidationException $exception): Response
    {
        $old = $request->all();
        unset($old['_csrf']);

        $this->session->flash(self::FORM_STATE, ['form' => $form, 'old' => $old, 'errors' => $exception->errors]);
        $this->session->flash('error', 'Certaines informations sont invalides : corrige les champs signalés.');

        return Response::redirect($url);
    }

    /**
     * Refus métier (conflit, valeur invalide) affiché en message sur la page. Introuvable et interdit restent
     * de vraies erreurs 404 / 403.
     */
    private function backWithMessage(string $url, HttpException $exception): Response
    {
        if (in_array($exception->status, [403, 404], true)) {
            throw $exception;
        }

        $this->session->flash('error', $exception instanceof ValidationException ? implode(' ', $exception->errors) : $exception->getMessage());

        return Response::redirect($url);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->attribute('user');
    }
}
