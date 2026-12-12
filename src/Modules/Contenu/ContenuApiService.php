<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Core\Http\HttpException;
use App\Core\Validation\Validator;
use App\Modules\Media\Media;
use App\Modules\Media\MediaRepository;
use App\Modules\Media\MediaService;
use App\Modules\Sites\Site;
use App\Shared\Enums\TypeArticle;
use App\Shared\Pagination;
use DateTimeImmutable;

/**
 * Lectures du contenu pour l'API des sites. Un site ne voit que SON contenu :
 *   - articles PUBLIÉS dont la date de publication est atteinte et la date de fin pas encore atteinte ;
 *   - pages PUBLIÉES.
 * Tout le reste (brouillon, archivé, planifié, expiré, contenu d'un autre site) répond 404.
 *
 * Performance : nombre de requêtes constant, quel que soit le nombre d'articles :
 * liste = 4 requêtes (total, page, images en un lot, modèles liés en un lot), fiche = 3, pages = 1 ou 2.
 */
final class ContenuApiService
{
    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly PageRepository $pages,
        private readonly MediaRepository $media,
        private readonly MediaService $mediaService,
        private readonly Validator $validator,
    ) {}

    /**
     * GET /api/v1/articles?type=&page=&limit= : les plus récents d'abord.
     *
     * @param array<string, mixed> $query
     *
     * @return array{items: list<array<string, mixed>>, pagination: Pagination}
     */
    public function articles(Site $site, array $query, ?DateTimeImmutable $now = null): array
    {
        $filters = $this->validator->validate($query, ContenuSchema::apiArticles());
        $pagination = new Pagination((int) ($filters['page'] ?? 1), (int) ($filters['limit'] ?? ContenuSchema::API_LIMIT));
        $type = $filters['type'] instanceof TypeArticle ? $filters['type'] : null;

        $result = $this->articles->visibleForSite($site->id, $type, $this->instant($now), $pagination);
        $images = $this->media->findMany(array_values(array_filter(array_map(
            static fn(Article $article): ?string => $article->imageMediaId,
            $result['items'],
        ))));
        $modeles = $this->articles->publishedModeles(array_values(array_filter(array_map(
            static fn(Article $article): ?string => $article->modeleId,
            $result['items'],
        ))), $site->id);

        return [
            'items' => array_map(fn(Article $article): array => $this->presentArticle($article, $images, $modeles), $result['items']),
            'pagination' => $result['pagination'],
        ];
    }

    /**
     * GET /api/v1/articles/{slug} : fiche complète (corps source + HTML sûr).
     *
     * @return array<string, mixed>
     */
    public function article(Site $site, string $slug, ?DateTimeImmutable $now = null): array
    {
        $article = $this->articles->findVisibleBySlug($site->id, $slug, $this->instant($now))
            ?? throw HttpException::notFound('Article introuvable.');
        $images = $this->media->findMany(array_filter([$article->imageMediaId]));
        $modeles = $this->articles->publishedModeles(array_filter([$article->modeleId]), $site->id);

        return [
            ...$this->presentArticle($article, $images, $modeles),
            'corps' => $article->corps ?? '',
            'corpsHtml' => Markdown::toHtml($article->corps),
        ];
    }

    /**
     * GET /api/v1/pages : liste légère (menu, plan du site), dans l'ordre choisi. Une requête.
     *
     * @return list<array<string, mixed>>
     */
    public function pages(Site $site): array
    {
        return array_map(static fn(Page $page): array => [
            'slug' => $page->slug,
            'titre' => $page->titre,
            'ordre' => $page->ordre,
            'updatedAt' => self::iso($page->updatedAt),
        ], $this->pages->publishedForSite($site->id));
    }

    /**
     * GET /api/v1/pages/{slug}
     *
     * @return array<string, mixed>
     */
    public function page(Site $site, string $slug): array
    {
        $page = $this->pages->findPublishedBySlug($site->id, $slug) ?? throw HttpException::notFound('Page introuvable.');
        $images = $this->media->findMany(array_filter([$page->imageMediaId]));

        return [
            'slug' => $page->slug,
            'titre' => $page->titre,
            'seoTitre' => $page->seoTitre ?? $page->titre,
            'metaDescription' => $page->metaDescription,
            'image' => $this->image($page->imageMediaId, $images),
            'corps' => $page->corps ?? '',
            'corpsHtml' => Markdown::toHtml($page->corps),
            'updatedAt' => self::iso($page->updatedAt),
        ];
    }

    /**
     * @param array<string, Media>                $images
     * @param array<string, array<string, mixed>> $modeles
     *
     * @return array<string, mixed>
     */
    private function presentArticle(Article $article, array $images, array $modeles): array
    {
        return [
            'slug' => $article->slug,
            'type' => $article->type->value,
            'typeLabel' => $article->type->label(),
            'titre' => $article->titre,
            'chapo' => $article->chapo,
            'image' => $this->image($article->imageMediaId, $images),
            'publieLe' => self::iso($article->publieLe ?? $article->createdAt),
            'finLe' => $article->finLe === null ? null : self::iso($article->finLe),
            // Modèle lié (promotion) : seulement s'il est publié et affiché par ce site, sinon null
            'modele' => $article->modeleId !== null ? ($modeles[$article->modeleId] ?? null) : null,
        ];
    }

    /**
     * Image au format de GET /api/v1/medias/{id}. Son choix a déjà été limité aux images partagées
     * ou à celles du site du contenu (ContenuService) : elle est servie sans revérification.
     *
     * @param array<string, Media> $images
     *
     * @return array<string, mixed>|null
     */
    private function image(?string $id, array $images): ?array
    {
        return $id !== null && isset($images[$id]) ? $this->mediaService->present($images[$id]) : null;
    }

    private function instant(?DateTimeImmutable $now): string
    {
        return ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s');
    }

    /**
     * « 2026-11-16 09:30:00 » (heure du serveur, Africa/Abidjan) → « 2026-11-16T09:30:00+00:00 » (ISO 8601).
     */
    private static function iso(string $value): string
    {
        return (new DateTimeImmutable($value))->format(DATE_ATOM);
    }
}
