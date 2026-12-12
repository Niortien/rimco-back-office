<?php

declare(strict_types=1);

namespace App\Modules\Media;

/**
 * Image de la médiathèque. site null = image partagée par tous les sites (ex. logo du groupe).
 */
final readonly class Media
{
    /**
     * @param list<int> $variants
     */
    public function __construct(
        public string $id,
        public ?string $siteId,
        public string $hash,
        public string $mime,
        public int $width,
        public int $height,
        public array $variants,
        public string $lqip,
        public ?string $alt,
        public string $originalName,
        public string $createdAt,
        public ?string $siteNom = null,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $variants = json_decode((string) $row['variants'], true);

        return new self(
            id: (string) $row['id'],
            siteId: isset($row['site_id']) ? (string) $row['site_id'] : null,
            hash: (string) $row['hash'],
            mime: (string) $row['mime'],
            width: (int) $row['width'],
            height: (int) $row['height'],
            variants: is_array($variants) ? array_values(array_map('intval', $variants)) : [],
            lqip: (string) $row['lqip'],
            alt: isset($row['alt']) ? (string) $row['alt'] : null,
            originalName: (string) $row['original_name'],
            createdAt: (string) $row['created_at'],
            siteNom: isset($row['site_nom']) ? (string) $row['site_nom'] : null,
        );
    }

    /**
     * Ligne du tableau de la médiathèque (JSON consommé par le tableau TanStack).
     * Les clés triables correspondent à MediaRepository::ORDER_COLUMNS.
     *
     * @return array<string, mixed>
     */
    public function toListArray(ImageProcessor $images): array
    {
        return [
            ...$this->toPublicArray($images),
            'nom' => $this->originalName,
            'dimensions' => $this->width . ' × ' . $this->height,
            'site' => $this->siteId === null ? 'Tous les sites' : ($this->siteNom ?? '—'),
            'createdAt' => $this->createdAt,
        ];
    }

    /**
     * Format renvoyé par l'API : tout ce qu'il faut pour une balise <img srcset> sans calcul côté site.
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(ImageProcessor $images): array
    {
        $sorted = $this->variants;
        sort($sorted);

        $srcset = array_map(
            fn(int $width): string => $images->url($this->hash, $width) . ' ' . $width . 'w',
            $sorted,
        );

        // Image par défaut : la plus proche de 800 px, bon compromis mobile / ordinateur.
        $default = $sorted === [] ? $this->width : array_reduce(
            $sorted,
            static fn(int $best, int $width): int => abs($width - 800) < abs($best - 800) ? $width : $best,
            $sorted[0],
        );

        return [
            'id' => $this->id,
            'alt' => $this->alt ?? '',
            'width' => $this->width,
            'height' => $this->height,
            'src' => $images->url($this->hash, $default),
            'srcset' => implode(', ', $srcset),
            'lqip' => $this->lqip,
        ];
    }
}
