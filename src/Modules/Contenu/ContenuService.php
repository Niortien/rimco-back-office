<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Core\Database;
use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Media\Media;
use App\Modules\Media\MediaRepository;
use App\Modules\Media\MediaService;
use App\Modules\Sites\Site;
use App\Modules\Sites\SiteRepository;
use App\Modules\Users\User;
use App\Shared\Enums\EtatArticle;
use App\Shared\Enums\StatutPublication;
use App\Shared\Pagination;
use App\Shared\Slug;
use DateTimeImmutable;

/**
 * Règles métier du contenu (back-office) : droits par rôle et par site, slugs uniques par site,
 * images et modèles autorisés, cycle de publication (brouillon → publié/planifié → archivé), duplication.
 * Les lectures de l'API des sites sont dans ContenuApiService.
 */
final class ContenuService
{
    /** Nombre d'images proposées dans un sélecteur (les plus récentes). */
    public const int SELECTOR_LIMIT = 60;

    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly PageRepository $pages,
        private readonly MediaRepository $media,
        private readonly MediaService $mediaService,
        private readonly SiteRepository $sites,
        private readonly Validator $validator,
        private readonly Database $db,
    ) {}

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }

    // ---- Articles ----------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $query filtres, tri et pagination (paramètres d'URL)
     *
     * @return array{items: list<Article>, pagination: Pagination}
     */
    public function listArticles(User $user, array $query): array
    {
        $filters = $this->validator->validate($query, ContenuSchema::articleFilters());

        return $this->articles->paginate($filters, $user->visibleSiteIds(), Pagination::fromQuery($query['page'] ?? 1, $query['limit'] ?? 25));
    }

    public function findArticleForUser(User $user, string $id): Article
    {
        $article = $this->articles->find($id);

        // 404 et non 403 : on ne révèle pas l'existence d'un contenu d'un autre site.
        if ($article === null || !ContenuAccess::canView($user, $article->siteId)) {
            throw HttpException::notFound('Article introuvable.');
        }

        return $article;
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createArticle(User $user, array $input, bool $publier = false): string
    {
        $this->assertCanCreate($user);
        $data = $this->validator->validate($input, ContenuSchema::article());
        $siteId = $this->editableSiteOrFail($user, (string) $data['site']);
        $data = $this->completeArticle($data, $siteId, null);

        return $this->db->transaction(function () use ($data, $user, $publier): string {
            $id = $this->articles->create($data, $user->id);

            if ($publier) {
                $this->articles->updateStatut($id, StatutPublication::Publie, $data['publieLe'] ?? $this->now()->format('Y-m-d H:i:s'));
            }

            return $id;
        });
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updateArticle(User $user, string $id, array $input): Article
    {
        $article = $this->findEditableArticle($user, $id);
        // Le site ne change pas : il fait partie de l'adresse de l'article et de ses droits.
        $data = $this->validator->validate([...$input, 'site' => $article->siteId], ContenuSchema::article());
        $data = $this->completeArticle($data, $article->siteId, $article->id);

        // Un article publié garde une date de publication (vide = celle qu'il avait déjà).
        if ($article->statut === StatutPublication::Publie && $data['publieLe'] === null) {
            $data['publieLe'] = $article->publieLe ?? $this->now()->format('Y-m-d H:i:s');
        }

        $this->articles->update($article->id, $data);

        return $article;
    }

    /**
     * Publier un article sans date = maintenant ; avec une date future = planifié.
     *
     * @param array<string, mixed> $input
     */
    public function changeArticleStatut(User $user, string $id, array $input): EtatArticle
    {
        $article = $this->findEditableArticle($user, $id);
        $target = $this->transitionOrFail($article->statut, $input);
        $publieLe = $article->publieLe;

        if ($target === StatutPublication::Publie && $publieLe === null) {
            $publieLe = $this->now()->format('Y-m-d H:i:s');
        }

        $this->articles->updateStatut($article->id, $target, $publieLe);

        return EtatArticle::of($target, $publieLe, $article->finLe, $this->now());
    }

    /**
     * Suppression physique d'un BROUILLON seulement : un article publié (vu par les sites) s'archive.
     */
    public function deleteArticle(User $user, string $id): Article
    {
        $article = $this->findEditableArticle($user, $id);
        $this->assertDeletable($article->statut, $article->titre);
        $this->articles->delete($article->id);

        return $article;
    }

    /**
     * Copie un article en BROUILLON sur un site (le même ou un autre) : texte, type, dates, image et modèle
     * sont repris quand ils restent autorisés sur le site cible, le slug est rendu unique.
     *
     * @param array<string, mixed> $input
     */
    public function duplicateArticle(User $user, string $id, array $input): string
    {
        $article = $this->findArticleForUser($user, $id);
        $this->assertCanCreate($user);
        $siteId = $this->editableSiteOrFail($user, (string) $this->validator->validate($input, ContenuSchema::dupliquer())['site']);

        $image = $article->imageMediaId !== null ? $this->media->find($article->imageMediaId) : null;
        $data = [
            'site' => $siteId,
            'type' => $article->type,
            'titre' => $article->titre,
            'slug' => $this->uniqueSlug($article->slug, fn(string $slug): bool => $this->articles->slugExists($siteId, $slug)),
            'chapo' => $article->chapo,
            'corps' => $article->corps,
            'image' => $image !== null && ContenuAccess::imageAllowed($image->siteId, $siteId) ? $image->id : null,
            'publieLe' => null,
            'finLe' => $article->finLe,
            'modele' => $article->modeleId !== null && $this->articles->modeleBelongsToSite($article->modeleId, $siteId) ? $article->modeleId : null,
        ];

        return $this->articles->create($data, $user->id);
    }

    // ---- Pages -------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $query
     *
     * @return array{items: list<Page>, pagination: Pagination}
     */
    public function listPages(User $user, array $query): array
    {
        $filters = $this->validator->validate($query, ContenuSchema::pageFilters());

        return $this->pages->paginate($filters, $user->visibleSiteIds(), Pagination::fromQuery($query['page'] ?? 1, $query['limit'] ?? 25));
    }

    public function findPageForUser(User $user, string $id): Page
    {
        $page = $this->pages->find($id);

        if ($page === null || !ContenuAccess::canView($user, $page->siteId)) {
            throw HttpException::notFound('Page introuvable.');
        }

        return $page;
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createPage(User $user, array $input, bool $publier = false): string
    {
        $this->assertCanCreate($user);
        $data = $this->validator->validate($input, ContenuSchema::page());
        $siteId = $this->editableSiteOrFail($user, (string) $data['site']);
        $data = $this->completePage($data, $siteId, null);

        return $this->pages->create($data, $user->id, $publier ? StatutPublication::Publie : StatutPublication::Brouillon);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updatePage(User $user, string $id, array $input): Page
    {
        $page = $this->findEditablePage($user, $id);
        $data = $this->validator->validate([...$input, 'site' => $page->siteId], ContenuSchema::page());
        $this->pages->update($page->id, $this->completePage($data, $page->siteId, $page->id));

        return $page;
    }

    /**
     * @param array<string, mixed> $input
     */
    public function changePageStatut(User $user, string $id, array $input): StatutPublication
    {
        $page = $this->findEditablePage($user, $id);
        $target = $this->transitionOrFail($page->statut, $input);
        $this->pages->updateStatut($page->id, $target);

        return $target;
    }

    public function deletePage(User $user, string $id): Page
    {
        $page = $this->findEditablePage($user, $id);
        $this->assertDeletable($page->statut, $page->titre);
        $this->pages->delete($page->id);

        return $page;
    }

    // ---- Formulaires : listes proposées ------------------------------------------------------------------------------

    /**
     * Sites sur lesquels l'utilisateur peut écrire (tous pour un administrateur, les siens pour un responsable).
     *
     * @return list<Site>
     */
    public function editableSites(User $user): array
    {
        if (!$user->role->canEditContenu()) {
            return [];
        }

        return $this->sites->all($user->visibleSiteIds());
    }

    /**
     * @return list<Site>
     */
    public function visibleSites(User $user): array
    {
        return $this->sites->all($user->visibleSiteIds());
    }

    /**
     * Images proposées : partagées + celles du site du contenu ; à la création (site pas encore choisi),
     * celles des sites de l'utilisateur. Le choix est revérifié à l'enregistrement (ContenuAccess::imageAllowed).
     *
     * @return list<Media>
     */
    public function selectableImages(User $user, ?string $siteId): array
    {
        return $this->media->selectable($siteId !== null ? [$siteId] : $user->visibleSiteIds(), self::SELECTOR_LIMIT);
    }

    /**
     * @return list<array{id: string, nom: string, marque: string}>
     */
    public function selectableModeles(User $user, ?string $siteId): array
    {
        return $this->articles->selectableModeles($siteId !== null ? [$siteId] : $user->visibleSiteIds());
    }

    public function imageOf(?string $mediaId): ?Media
    {
        return $mediaId === null ? null : $this->media->find($mediaId);
    }

    /**
     * @return array<string, mixed> format de l'API médias (src, srcset, width, height, lqip, alt)
     */
    public function presentImage(Media $media): array
    {
        return $this->mediaService->present($media);
    }

    /**
     * Aperçu du Markdown (bouton « Aperçu » du formulaire) : même conversion que l'API.
     *
     * @param array<string, mixed> $input
     */
    public function apercu(array $input): string
    {
        $data = $this->validator->validate($input, ContenuSchema::apercu());

        return Markdown::toHtml(is_string($data['corps']) ? $data['corps'] : null);
    }

    // ---- Règles internes ---------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function completeArticle(array $data, string $siteId, ?string $id): array
    {
        $data['site'] = $siteId;
        $data['slug'] = $this->slugOrFail($data['slug'] ?? null, (string) $data['titre']);

        if ($this->articles->slugExists($siteId, $data['slug'], $id)) {
            throw new ValidationException(['slug' => 'Un autre article de ce site utilise déjà cette adresse.']);
        }

        if (is_string($data['publieLe']) && is_string($data['finLe']) && $data['finLe'] <= $data['publieLe']) {
            throw new ValidationException(['finLe' => 'La date de fin doit être postérieure à la date de publication.']);
        }

        if (is_string($data['image'])) {
            $this->assertImageAllowed($data['image'], $siteId);
        }

        if (is_string($data['modele']) && !$this->articles->modeleBelongsToSite($data['modele'], $siteId)) {
            throw new ValidationException(['modele' => 'Choisis un modèle d\'une marque affichée par ce site.']);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function completePage(array $data, string $siteId, ?string $id): array
    {
        $data['site'] = $siteId;
        $data['slug'] = $this->slugOrFail($data['slug'] ?? null, (string) $data['titre']);
        $data['ordre'] = (int) ($data['ordre'] ?? 0);

        if ($this->pages->slugExists($siteId, $data['slug'], $id)) {
            throw new ValidationException(['slug' => 'Une autre page de ce site utilise déjà cette adresse.']);
        }

        if (is_string($data['image'])) {
            $this->assertImageAllowed($data['image'], $siteId);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function transitionOrFail(StatutPublication $current, array $input): StatutPublication
    {
        $data = $this->validator->validate($input, ContenuSchema::changeStatut());

        /** @var StatutPublication $target */
        $target = $data['statut'];

        if (!$current->canMoveTo($target)) {
            throw HttpException::conflict(sprintf('Impossible de passer de « %s » à « %s ».', $current->label(), $target->label()), 'INVALID_TRANSITION');
        }

        return $target;
    }

    private function assertDeletable(StatutPublication $statut, string $titre): void
    {
        if (!$statut->canBeDeleted()) {
            throw HttpException::conflict(
                sprintf('Seul un brouillon se supprime. « %s » est %s : archive-le plutôt.', $titre, mb_strtolower($statut->label())),
                'CONTENU_NOT_DRAFT',
            );
        }
    }

    private function slugOrFail(mixed $slug, string $titre): string
    {
        $slug = is_string($slug) ? $slug : Slug::from($titre, ContenuSchema::SLUG_MAX);

        if ($slug === '') {
            throw new ValidationException(['slug' => 'Adresse impossible à déduire du titre : saisis-la (lettres, chiffres, tirets).']);
        }

        return $slug;
    }

    /**
     * « promo-noel » déjà pris → « promo-noel-2 », « promo-noel-3 »…
     *
     * @param callable(string): bool $exists
     */
    private function uniqueSlug(string $slug, callable $exists): string
    {
        $candidate = $slug;

        for ($n = 2; $exists($candidate); ++$n) {
            $suffix = '-' . $n;
            $candidate = rtrim(substr($slug, 0, ContenuSchema::SLUG_MAX - strlen($suffix)), '-') . $suffix;
        }

        return $candidate;
    }

    private function assertImageAllowed(string $mediaId, string $siteId): void
    {
        $media = $this->media->find($mediaId);

        if ($media === null || !ContenuAccess::imageAllowed($media->siteId, $siteId)) {
            throw new ValidationException(['image' => 'Image introuvable ou réservée à un autre site.']);
        }
    }

    /**
     * Site choisi dans un formulaire : il doit exister et l'utilisateur doit pouvoir y écrire.
     */
    private function editableSiteOrFail(User $user, string $siteId): string
    {
        if (!ContenuAccess::canEdit($user, $siteId) || $this->sites->all([$siteId]) === []) {
            throw new ValidationException(['site' => 'Choisis un de tes sites.']);
        }

        return $siteId;
    }

    private function findEditableArticle(User $user, string $id): Article
    {
        $article = $this->findArticleForUser($user, $id);
        $this->assertCanEdit($user, $article->siteId);

        return $article;
    }

    private function findEditablePage(User $user, string $id): Page
    {
        $page = $this->findPageForUser($user, $id);
        $this->assertCanEdit($user, $page->siteId);

        return $page;
    }

    private function assertCanEdit(User $user, string $siteId): void
    {
        if (!ContenuAccess::canEdit($user, $siteId)) {
            throw HttpException::forbidden('Ton rôle permet seulement de consulter le contenu.');
        }
    }

    public function assertCanCreate(User $user): void
    {
        if (!ContenuAccess::canCreate($user)) {
            throw HttpException::forbidden('Ton rôle permet seulement de consulter le contenu.');
        }
    }
}
