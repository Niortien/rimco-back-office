<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Core\Database;
use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Media\Media;
use App\Modules\Media\MediaRepository;
use App\Modules\Media\MediaService;
use App\Modules\Sites\SiteRepository;
use App\Modules\Users\User;
use App\Shared\Enums\StatutPublication;
use App\Shared\Pagination;
use App\Shared\Slug;

/**
 * Règles métier du catalogue (back-office) : droits par rôle et par site, slugs uniques,
 * images autorisées, cycle de publication, galerie et versions.
 * Les lectures de l'API des sites sont dans CatalogueApiService.
 */
final class CatalogueService
{
    /** Nombre d'images proposées dans un sélecteur (les plus récentes). */
    public const int SELECTOR_LIMIT = 60;

    public function __construct(
        private readonly MarqueRepository $marques,
        private readonly ModeleRepository $modeles,
        private readonly VersionRepository $versions,
        private readonly MediaRepository $media,
        private readonly MediaService $mediaService,
        private readonly SiteRepository $sites,
        private readonly Validator $validator,
        private readonly Database $db,
    ) {}

    // ---- Marques -------------------------------------------------------------------------------------------------

    /**
     * @return list<Marque>
     */
    public function marquesForUser(User $user): array
    {
        return $this->marques->all($user->visibleSiteIds());
    }

    public function findMarqueForUser(User $user, string $id): Marque
    {
        $marque = $this->marques->find($id);

        // 404 et non 403 : on ne révèle pas l'existence d'une marque d'un autre site.
        if ($marque === null || !CatalogueAccess::canView($user, $marque)) {
            throw HttpException::notFound('Marque introuvable.');
        }

        return $marque;
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createMarque(User $user, array $input): string
    {
        $this->assertCanManageMarques($user);
        $data = $this->validateMarque($input, null);

        return $this->db->transaction(function () use ($data): string {
            $id = $this->marques->create($data);
            $this->marques->replaceSites($id, $data['sites']);

            return $id;
        });
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updateMarque(User $user, string $id, array $input): void
    {
        $this->assertCanManageMarques($user);
        $marque = $this->findMarqueForUser($user, $id);
        $data = $this->validateMarque($input, $marque->id);

        $this->db->transaction(function () use ($marque, $data): void {
            $this->marques->update($marque->id, $data);
            $this->marques->replaceSites($marque->id, $data['sites']);
        });
    }

    /**
     * Une marque qui a des modèles ne se supprime pas (ils disparaîtraient des sites) : on la désactive.
     */
    public function deleteMarque(User $user, string $id): Marque
    {
        $this->assertCanManageMarques($user);
        $marque = $this->findMarqueForUser($user, $id);

        if ($marque->nombreModeles > 0) {
            throw HttpException::conflict(sprintf(
                'La marque « %s » a %d modèle%s : désactive-la plutôt que de la supprimer.',
                $marque->nom,
                $marque->nombreModeles,
                $marque->nombreModeles > 1 ? 's' : '',
            ), 'MARQUE_NOT_EMPTY');
        }

        $this->marques->delete($marque->id);

        return $marque;
    }

    // ---- Modèles -------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $query filtres, tri et pagination (paramètres d'URL)
     *
     * @return array{items: list<Modele>, pagination: Pagination}
     */
    public function listModeles(User $user, array $query): array
    {
        $filters = $this->validator->validate($query, CatalogueSchema::filters());

        return $this->modeles->paginate(
            $filters,
            $user->visibleSiteIds(),
            Pagination::fromQuery($query['page'] ?? 1, $query['limit'] ?? 25),
        );
    }

    /**
     * @return array{modele: Modele, marque: Marque}
     */
    public function findModeleForUser(User $user, string $id): array
    {
        $modele = $this->modeles->find($id);
        $marque = $modele === null ? null : $this->marques->find($modele->marqueId);

        if ($modele === null || $marque === null || !CatalogueAccess::canView($user, $marque)) {
            throw HttpException::notFound('Modèle introuvable.');
        }

        return ['modele' => $modele, 'marque' => $marque];
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createModele(User $user, array $input): string
    {
        $this->assertCanEditSomething($user);
        $data = $this->validator->validate($input, CatalogueSchema::modele());
        $marque = $this->marques->find((string) $data['marque']);

        if ($marque === null || !CatalogueAccess::canEditModeles($user, $marque)) {
            throw new ValidationException(['marque' => 'Choisis une marque de tes sites.']);
        }

        $data = $this->completeModele($user, $marque, $data, null);

        return $this->modeles->create($data);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updateModele(User $user, string $id, array $input): void
    {
        ['modele' => $modele, 'marque' => $marque] = $this->findEditableModele($user, $id);
        // La marque ne change pas : elle fait partie de l'adresse du modèle sur les sites.
        $data = $this->validator->validate([...$input, 'marque' => $marque->id], CatalogueSchema::modele());

        $this->modeles->update($modele->id, $this->completeModele($user, $marque, $data, $modele->id));
    }

    /**
     * @param array<string, mixed> $input
     */
    public function changeStatut(User $user, string $id, array $input): StatutPublication
    {
        ['modele' => $modele] = $this->findEditableModele($user, $id);
        $data = $this->validator->validate($input, CatalogueSchema::changeStatut());

        /** @var StatutPublication $target */
        $target = $data['statut'];

        if (!$modele->statut->canMoveTo($target)) {
            throw HttpException::conflict(sprintf(
                'Impossible de passer de « %s » à « %s ».',
                $modele->statut->label(),
                $target->label(),
            ), 'INVALID_TRANSITION');
        }

        $this->modeles->updateStatut($modele->id, $target);

        return $target;
    }

    /**
     * Suppression physique d'un BROUILLON seulement : un modèle publié (ou l'ayant été) s'archive.
     */
    public function deleteModele(User $user, string $id): Modele
    {
        ['modele' => $modele] = $this->findEditableModele($user, $id);

        if (!$modele->statut->canBeDeleted()) {
            throw HttpException::conflict(
                sprintf('Seul un brouillon se supprime. « %s » est %s : archive-le plutôt.', $modele->nom, mb_strtolower($modele->statut->label())),
                'MODELE_NOT_DRAFT',
            );
        }

        $this->modeles->delete($modele->id);

        return $modele;
    }

    // ---- Galerie -------------------------------------------------------------------------------------------------

    /**
     * Images de la galerie, dans l'ordre (une seule requête pour toutes les images).
     *
     * @return list<Media>
     */
    public function gallery(Modele $modele): array
    {
        $ids = $this->modeles->galleryIds($modele->id);
        $media = $this->media->findMany($ids);

        return array_values(array_filter(array_map(static fn(string $id): ?Media => $media[$id] ?? null, $ids)));
    }

    /**
     * @param array<string, mixed> $input
     */
    public function addToGallery(User $user, string $modeleId, array $input): int
    {
        ['modele' => $modele, 'marque' => $marque] = $this->findEditableModele($user, $modeleId);
        $data = $this->validator->validate($input, CatalogueSchema::galerieAjout());

        /** @var list<string> $ids */
        $ids = $data['medias'];

        foreach ($ids as $mediaId) {
            $this->assertImageAllowed($mediaId, CatalogueAccess::imageSiteIds($user, $marque), 'medias');
        }

        $this->db->transaction(function () use ($modele, $ids): void {
            $this->modeles->addToGallery($modele->id, $ids);
            $this->modeles->touch($modele->id);
        });

        return count($ids);
    }

    public function removeFromGallery(User $user, string $modeleId, string $mediaId): void
    {
        ['modele' => $modele] = $this->findEditableModele($user, $modeleId);

        if ($this->modeles->removeFromGallery($modele->id, $mediaId) === 0) {
            throw HttpException::notFound('Cette image n\'est pas dans la galerie.');
        }

        $this->modeles->touch($modele->id);
    }

    /**
     * Monte ou descend une image d'un rang dans la galerie.
     *
     * @param array<string, mixed> $input
     */
    public function moveInGallery(User $user, string $modeleId, string $mediaId, array $input): void
    {
        ['modele' => $modele] = $this->findEditableModele($user, $modeleId);
        $data = $this->validator->validate($input, CatalogueSchema::galerieDeplacement());
        $ids = Galerie::deplacer($this->modeles->galleryIds($modele->id), $mediaId, (string) $data['sens'])
            ?? throw HttpException::notFound('Cette image n\'est pas dans la galerie.');

        $this->db->transaction(function () use ($modele, $ids): void {
            $this->modeles->reorderGallery($modele->id, $ids);
            $this->modeles->touch($modele->id);
        });
    }

    // ---- Versions ------------------------------------------------------------------------------------------------

    /**
     * @return list<Version>
     */
    public function versionsOf(Modele $modele): array
    {
        return $this->versions->forModele($modele->id);
    }

    /**
     * @return array{version: Version, modele: Modele, marque: Marque}
     */
    public function findVersionForUser(User $user, string $id): array
    {
        $version = $this->versions->find($id) ?? throw HttpException::notFound('Version introuvable.');

        try {
            $context = $this->findModeleForUser($user, $version->modeleId);
        } catch (HttpException) {
            throw HttpException::notFound('Version introuvable.');
        }

        return ['version' => $version, ...$context];
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createVersion(User $user, string $modeleId, array $input): string
    {
        ['modele' => $modele] = $this->findEditableModele($user, $modeleId);
        $data = $this->validateVersion($input);

        return $this->db->transaction(function () use ($modele, $data): string {
            $id = $this->versions->create($modele->id, $data);
            $this->modeles->touch($modele->id);

            return $id;
        });
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updateVersion(User $user, string $id, array $input): Version
    {
        ['version' => $version, 'marque' => $marque] = $this->findVersionForUser($user, $id);
        $this->assertCanEditModeles($user, $marque);
        $data = $this->validateVersion($input);

        $this->db->transaction(function () use ($version, $data): void {
            $this->versions->update($version->id, $data);
            $this->modeles->touch($version->modeleId);
        });

        return $version;
    }

    public function deleteVersion(User $user, string $id): Version
    {
        ['version' => $version, 'marque' => $marque] = $this->findVersionForUser($user, $id);
        $this->assertCanEditModeles($user, $marque);

        $this->db->transaction(function () use ($version): void {
            $this->versions->delete($version->id);
            $this->modeles->touch($version->modeleId);
        });

        return $version;
    }

    // ---- Images --------------------------------------------------------------------------------------------------

    /**
     * Images proposées dans les sélecteurs : pour un logo de marque (administrateur), toutes les images ;
     * pour un modèle, les images partagées et celles des sites autorisés (CatalogueAccess::imageSiteIds).
     *
     * @return list<Media>
     */
    public function selectableImages(User $user, ?Marque $pourModeleDe = null): array
    {
        $siteIds = $pourModeleDe === null ? null : CatalogueAccess::imageSiteIds($user, $pourModeleDe);

        return $this->media->selectable($siteIds, self::SELECTOR_LIMIT);
    }

    /**
     * @param list<string|null> $ids
     *
     * @return array<string, Media>
     */
    public function imagesById(array $ids): array
    {
        return $this->media->findMany(array_values(array_filter($ids, is_string(...))));
    }

    /**
     * @return array<string, mixed> format de l'API médias (src, srcset, width, height, lqip, alt)
     */
    public function presentImage(Media $media): array
    {
        return $this->mediaService->present($media);
    }

    // ---- Règles internes -----------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function validateMarque(array $input, ?string $id): array
    {
        $data = $this->validator->validate($input, CatalogueSchema::marque());
        $data['slug'] = $this->slugOrFail($data['slug'] ?? null, (string) $data['nom']);
        $data['ordre'] = (int) ($data['ordre'] ?? 0);
        $data['actif'] = $data['actif'] ?? true;
        // Règle « uuids » : liste de chaînes déjà validées
        $siteIds = is_array($data['sites']) ? array_values(array_filter($data['sites'], is_string(...))) : [];
        $data['sites'] = $siteIds;

        if ($this->marques->slugExists($data['slug'], $id)) {
            throw new ValidationException(['slug' => 'Une autre marque utilise déjà cette adresse.']);
        }

        if (count($this->sites->all($siteIds)) !== count($siteIds)) {
            throw new ValidationException(['sites' => 'Site inconnu.']);
        }

        if (is_string($data['logo'])) {
            // Logo : une image partagée, ou une image d'un des sites qui affichent la marque.
            $this->assertImageAllowed($data['logo'], $siteIds, 'logo');
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function completeModele(User $user, Marque $marque, array $data, ?string $id): array
    {
        $data['slug'] = $this->slugOrFail($data['slug'] ?? null, (string) $data['nom']);
        $data['ordre'] = (int) ($data['ordre'] ?? 0);

        if ($this->modeles->slugExists($marque->id, $data['slug'], $id)) {
            throw new ValidationException(['slug' => sprintf('Un autre modèle %s utilise déjà cette adresse.', $marque->nom)]);
        }

        if (is_string($data['image'])) {
            $this->assertImageAllowed($data['image'], CatalogueAccess::imageSiteIds($user, $marque), 'image');
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function validateVersion(array $input): array
    {
        $input['prix'] = Prix::normaliserSaisie($input['prix'] ?? null);
        // Cases cochées (liste de base) + saisie libre → une ligne par équipement (stockage inchangé)
        $input['equipements'] = Equipements::fusionner($input['equipements'] ?? null, $input['equipementsAutres'] ?? null);
        unset($input['equipementsAutres']);
        $data = $this->validator->validate($input, CatalogueSchema::version());
        $data['ordre'] = (int) ($data['ordre'] ?? 0);
        $data['actif'] = $data['actif'] ?? true;

        return $data;
    }

    private function slugOrFail(mixed $slug, string $nom): string
    {
        $slug = is_string($slug) ? $slug : Slug::from($nom);

        if ($slug === '') {
            throw new ValidationException(['slug' => 'Adresse impossible à déduire du nom : saisis-la (lettres, chiffres, tirets).']);
        }

        return $slug;
    }

    /**
     * L'image doit exister et être partagée ou appartenir à l'un des sites autorisés.
     *
     * @param list<string> $siteIds
     */
    private function assertImageAllowed(string $mediaId, array $siteIds, string $field): void
    {
        $media = $this->media->find($mediaId);

        if ($media === null || ($media->siteId !== null && !in_array($media->siteId, $siteIds, true))) {
            throw new ValidationException([$field => 'Image introuvable ou réservée à un site qui n\'affiche pas cette marque.']);
        }
    }

    /**
     * @return array{modele: Modele, marque: Marque}
     */
    private function findEditableModele(User $user, string $id): array
    {
        $context = $this->findModeleForUser($user, $id);
        $this->assertCanEditModeles($user, $context['marque']);

        return $context;
    }

    private function assertCanEditModeles(User $user, Marque $marque): void
    {
        if (!CatalogueAccess::canEditModeles($user, $marque)) {
            throw HttpException::forbidden('Ton rôle permet seulement de consulter le catalogue.');
        }
    }

    public function assertCanEditSomething(User $user): void
    {
        if (!$user->role->canEditCatalogue()) {
            throw HttpException::forbidden('Ton rôle permet seulement de consulter le catalogue.');
        }
    }

    public function assertCanManageMarques(User $user): void
    {
        if (!CatalogueAccess::canManageMarques($user)) {
            throw HttpException::forbidden('Seul un administrateur peut gérer les marques.');
        }
    }
}
