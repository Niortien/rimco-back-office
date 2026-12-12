<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Core\Http\HttpException;
use App\Core\Validation\Validator;
use App\Modules\Media\Media;
use App\Modules\Media\MediaRepository;
use App\Modules\Media\MediaService;
use App\Modules\Sites\Site;
use App\Shared\Enums\CategorieVehicule;

/**
 * Lectures du catalogue pour l'API des sites. Un site ne voit que :
 *   - les marques ACTIVES qui lui sont liées (site_marques) ;
 *   - les modèles PUBLIÉS de ces marques ;
 *   - les versions ACTIVES de ces modèles.
 * Tout le reste répond 404 (on ne révèle pas l'existence d'un brouillon ou d'une marque d'un autre site).
 *
 * Performance : nombre de requêtes constant, quel que soit le nombre de modèles ou d'images
 * (prix « à partir de » calculé par sous-requête, images chargées en un seul lot).
 */
final class CatalogueApiService
{
    public function __construct(
        private readonly MarqueRepository $marques,
        private readonly ModeleRepository $modeles,
        private readonly VersionRepository $versions,
        private readonly MediaRepository $media,
        private readonly MediaService $mediaService,
        private readonly Validator $validator,
    ) {}

    /**
     * GET /api/v1/marques : 2 requêtes (marques + images).
     *
     * @return list<array<string, mixed>>
     */
    public function marques(Site $site): array
    {
        $marques = $this->marques->activeForSite($site->id);
        $images = $this->media->findMany(array_values(array_filter(array_map(
            static fn(Marque $marque): ?string => $marque->logoMediaId,
            $marques,
        ))));

        return array_map(fn(Marque $marque): array => $this->presentMarque($marque, $images), $marques);
    }

    /**
     * GET /api/v1/marques/{slug}/modeles : 3 requêtes (marque, modèles avec prix, images).
     *
     * @param array<string, mixed> $query
     *
     * @return array{marque: array<string, mixed>, modeles: list<array<string, mixed>>}
     */
    public function modeles(Site $site, string $marqueSlug, array $query): array
    {
        $filters = $this->validator->validate($query, CatalogueSchema::apiModeles());
        $marque = $this->marqueOrFail($site, $marqueSlug);
        $categorie = $filters['categorie'] instanceof CategorieVehicule ? $filters['categorie'] : null;
        $modeles = $this->modeles->publishedForMarque($marque->id, $categorie);

        $images = $this->media->findMany(array_values(array_filter([
            $marque->logoMediaId,
            ...array_map(static fn(Modele $modele): ?string => $modele->imageMediaId, $modeles),
        ])));

        return [
            'marque' => $this->presentMarque($marque, $images),
            'modeles' => array_map(fn(Modele $modele): array => $this->presentModele($modele, $images), $modeles),
        ];
    }

    /**
     * GET /api/v1/marques/{marque}/modeles/{slug} : fiche complète en 5 requêtes
     * (marque, modèle, versions actives, ordre de la galerie, toutes les images en un lot).
     *
     * @return array<string, mixed>
     */
    public function modele(Site $site, string $marqueSlug, string $slug): array
    {
        $marque = $this->marqueOrFail($site, $marqueSlug);
        $modele = $this->modeles->findPublished($marque->id, $slug) ?? throw HttpException::notFound('Modèle introuvable.');
        $versions = $this->versions->forModele($modele->id, true);
        $galleryIds = $this->modeles->galleryIds($modele->id);

        $images = $this->media->findMany(array_values(array_filter([$marque->logoMediaId, $modele->imageMediaId, ...$galleryIds])));

        return [
            ...$this->presentModele($modele, $images),
            'description' => $modele->description,
            'marque' => $this->presentMarque($marque, $images),
            'galerie' => array_values(array_map(
                fn(Media $media): array => $this->mediaService->present($media),
                array_filter(array_map(static fn(string $id): ?Media => $images[$id] ?? null, $galleryIds)),
            )),
            'versions' => array_map(static fn(Version $version): array => $version->toPublicArray(), $versions),
        ];
    }

    private function marqueOrFail(Site $site, string $slug): Marque
    {
        return $this->marques->activeForSiteBySlug($site->id, $slug) ?? throw HttpException::notFound('Marque introuvable.');
    }

    /**
     * @param array<string, Media> $images
     *
     * @return array<string, mixed>
     */
    private function presentMarque(Marque $marque, array $images): array
    {
        return [
            'slug' => $marque->slug,
            'nom' => $marque->nom,
            'description' => $marque->description,
            'logo' => $this->image($marque->logoMediaId, $images),
            'nombreModeles' => $marque->nombrePublies,
        ];
    }

    /**
     * @param array<string, Media> $images
     *
     * @return array<string, mixed>
     */
    private function presentModele(Modele $modele, array $images): array
    {
        return [
            'slug' => $modele->slug,
            'nom' => $modele->nom,
            'categorie' => $modele->categorie->value,
            'categorieLabel' => $modele->categorie->label(),
            'accroche' => $modele->accroche,
            'image' => $this->image($modele->imageMediaId, $images),
            'prixAPartirDe' => $modele->prixAPartirDe,
        ];
    }

    /**
     * Image au format de GET /api/v1/medias/{id}. Elle est servie dès que l'élément du catalogue est visible :
     * son choix a déjà été limité aux images partagées ou des sites qui affichent la marque (CatalogueService).
     *
     * @param array<string, Media> $images
     *
     * @return array<string, mixed>|null
     */
    private function image(?string $id, array $images): ?array
    {
        return $id !== null && isset($images[$id]) ? $this->mediaService->present($images[$id]) : null;
    }
}
