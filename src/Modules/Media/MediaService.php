<?php

declare(strict_types=1);

namespace App\Modules\Media;

use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Sites\Site;
use App\Modules\Users\User;
use App\Shared\Enums\Permission;
use App\Shared\Pagination;
use App\Shared\Uuid;

final class MediaService
{
    public function __construct(
        private readonly MediaRepository $media,
        private readonly ImageProcessor $images,
        private readonly Validator $validator,
        private readonly int $maxBytes,
    ) {}

    /**
     * @param array<string, mixed>|null $file  entrée de $_FILES
     * @param array<string, mixed>      $input champs du formulaire (alt, site)
     */
    public function upload(User $user, ?array $file, array $input): Media
    {
        if (!$user->role->canManageMedia()) {
            throw HttpException::forbidden('Ton rôle ne permet pas d\'ajouter des images.');
        }

        $data = $this->validator->validate($input, MediaSchema::upload());
        $siteId = is_string($data['site']) ? $data['site'] : null;

        if ($siteId === null ? !$user->can(Permission::MediaShareGlobal) : !$user->canAccessSite($siteId)) {
            throw new ValidationException(['site' => 'Choisis un site auquel tu as accès.']);
        }

        $tmpPath = $this->checkUpload($file);
        $processed = $this->images->process($tmpPath);

        // Image identique déjà présente pour CE site (ou déjà partagée) : on réutilise sa fiche.
        // Pour un autre site, on crée une nouvelle fiche ; les fichiers WebP, nommés par l'empreinte, restent communs.
        $existing = $this->media->findByHashForSite($processed->hash, $siteId);

        if ($existing !== null) {
            return $existing;
        }

        $media = new Media(
            id: Uuid::v7(),
            siteId: $siteId,
            hash: $processed->hash,
            mime: $processed->mime,
            width: $processed->width,
            height: $processed->height,
            variants: $processed->variants,
            lqip: $processed->lqip,
            alt: is_string($data['alt']) ? $data['alt'] : null,
            originalName: mb_substr(basename((string) ($file['name'] ?? 'image')), 0, 190),
            createdAt: date('Y-m-d H:i:s'),
        );

        $this->media->create($media, $user->id);

        return $media;
    }

    /**
     * @param array<string, mixed> $query filtres, tri et pagination (paramètres d'URL)
     *
     * @return array{items: list<Media>, pagination: Pagination}
     */
    public function listForUser(User $user, array $query): array
    {
        $filters = $this->validator->validate($query, MediaSchema::filters());

        return $this->media->paginate(
            $filters,
            $user->visibleSiteIds(),
            Pagination::fromQuery($query['page'] ?? 1, $query['limit'] ?? null, 24),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function presentRow(Media $media): array
    {
        return $media->toListArray($this->images);
    }

    /**
     * Une image est visible par un site si elle est partagée ou si elle lui appartient.
     */
    public function findForSite(Site $site, string $id): Media
    {
        $media = $this->media->find($id);

        if ($media === null || ($media->siteId !== null && $media->siteId !== $site->id)) {
            throw HttpException::notFound('Image introuvable.');
        }

        return $media;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Media $media): array
    {
        return $media->toPublicArray($this->images);
    }

    /**
     * @param array<string, mixed>|null $file
     */
    private function checkUpload(?array $file): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($file === null || $error === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException(['fichier' => 'Choisis une image.']);
        }

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > $this->maxBytes) {
            throw new ValidationException(['fichier' => sprintf('Image trop lourde (%d Mo maximum).', intdiv($this->maxBytes, 1024 * 1024))]);
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');

        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($tmpPath)) {
            throw new ValidationException(['fichier' => 'L\'envoi a échoué. Réessaie.']);
        }

        return $tmpPath;
    }
}
