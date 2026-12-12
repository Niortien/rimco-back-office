<?php

declare(strict_types=1);

namespace App\Modules\Media;

use App\Core\Http\ValidationException;
use finfo;
use GdImage;
use RuntimeException;

/**
 * Transforme une image envoyée en versions WebP légères, prêtes pour un srcset :
 *
 *   1. vérifie le VRAI type du fichier (son contenu, pas son extension) ;
 *   2. refuse les images aux dimensions démesurées (« bombes » de décompression) ;
 *   3. réencode l'image : tout code caché dans le fichier d'origine est éliminé ;
 *   4. génère une version par largeur configurée (sans jamais agrandir) ;
 *   5. calcule un aperçu flou minuscule (LQIP) affiché pendant le chargement ;
 *   6. nomme les fichiers par l'empreinte SHA-256 du contenu : une image modifiée
 *      a une nouvelle adresse, donc le navigateur et le CDN peuvent garder les fichiers 1 an.
 */
final class ImageProcessor
{
    private const array ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    private const int LQIP_WIDTH = 24;

    /**
     * @param list<int> $widths
     */
    public function __construct(
        private readonly string $outputDirectory,
        private readonly string $publicUrl,
        private readonly array $widths,
        private readonly int $quality,
        private readonly int $maxPixels,
    ) {}

    public function process(string $sourcePath): ProcessedImage
    {
        if (!function_exists('imagewebp')) {
            throw new RuntimeException('L\'extension GD avec le support WebP est requise (extension=gd dans php.ini).');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($sourcePath);

        if (!in_array($mime, self::ALLOWED_TYPES, true)) {
            throw new ValidationException(['fichier' => 'Formats acceptés : JPEG, PNG ou WebP.']);
        }

        $size = getimagesize($sourcePath);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new ValidationException(['fichier' => 'Image illisible.']);
        }

        if ($size[0] * $size[1] > $this->maxPixels) {
            throw new ValidationException(['fichier' => 'Image trop grande (dimensions).']);
        }

        $image = $this->load($sourcePath, $mime);
        $width = imagesx($image);
        $height = imagesy($image);
        $hash = (string) hash_file('sha256', $sourcePath);
        $directory = $this->directoryFor($hash);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Impossible de créer le dossier des médias.');
        }

        $variants = $this->targetWidths($width);

        foreach ($variants as $variantWidth) {
            $file = sprintf('%s/%d.webp', $directory, $variantWidth);

            if (!is_file($file)) {
                $this->writeWebp($this->resize($image, $variantWidth), $file, $this->quality);
            }
        }

        return new ProcessedImage($hash, $mime, $width, $height, $variants, $this->lqip($image));
    }

    public function url(string $hash, int $width): string
    {
        return sprintf('%s/%s/%s/%d.webp', $this->publicUrl, substr($hash, 0, 2), $hash, $width);
    }

    /**
     * @return list<int>
     */
    private function targetWidths(int $originalWidth): array
    {
        $widths = array_values(array_filter($this->widths, static fn(int $w): bool => $w < $originalWidth));

        // L'original sert de plus grande version s'il est plus petit que la largeur maximale configurée.
        if ($this->widths === [] || $originalWidth <= max($this->widths)) {
            $widths[] = $originalWidth;
        } else {
            $widths[] = max($this->widths);
        }

        return array_values(array_unique($widths));
    }

    private function load(string $path, string $mime): GdImage
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };

        if (!$image instanceof GdImage) {
            throw new ValidationException(['fichier' => 'Image illisible ou corrompue.']);
        }

        return $mime === 'image/jpeg' ? $this->applyExifOrientation($image, $path) : $image;
    }

    /**
     * Les photos de téléphone sont souvent stockées « couchées » avec une indication de rotation (EXIF).
     */
    private function applyExifOrientation(GdImage $image, string $path): GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function resize(GdImage $image, int $width): GdImage
    {
        if ($width === imagesx($image)) {
            return $image;
        }

        $resized = imagescale($image, $width, -1, IMG_BICUBIC);

        if (!$resized instanceof GdImage) {
            throw new RuntimeException('Redimensionnement impossible.');
        }

        return $resized;
    }

    /**
     * Écrit dans un fichier temporaire puis renomme : un visiteur ne reçoit jamais un fichier à moitié écrit.
     */
    private function writeWebp(GdImage $image, string $file, int $quality): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $temporary = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (!imagewebp($image, $temporary, $quality) || !rename($temporary, $file)) {
            @unlink($temporary);
            throw new RuntimeException('Écriture de l\'image impossible.');
        }
    }

    private function lqip(GdImage $image): string
    {
        $tiny = $this->resize($image, min(self::LQIP_WIDTH, imagesx($image)));
        imagealphablending($tiny, false);
        imagesavealpha($tiny, true);

        ob_start();
        imagewebp($tiny, null, 30);

        return 'data:image/webp;base64,' . base64_encode((string) ob_get_clean());
    }

    private function directoryFor(string $hash): string
    {
        return sprintf('%s/%s/%s', $this->outputDirectory, substr($hash, 0, 2), $hash);
    }
}
