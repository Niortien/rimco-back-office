<?php

declare(strict_types=1);

namespace App\Modules\Media;

final readonly class ProcessedImage
{
    /**
     * @param list<int> $variants largeurs générées, en pixels
     */
    public function __construct(
        public string $hash,
        public string $mime,
        public int $width,
        public int $height,
        public array $variants,
        public string $lqip,
    ) {}
}
