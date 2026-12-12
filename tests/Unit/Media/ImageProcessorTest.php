<?php

declare(strict_types=1);

namespace Tests\Unit\Media;

use App\Core\Http\ValidationException;
use App\Modules\Media\ImageProcessor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ImageProcessorTest extends TestCase
{
    private string $workDir;
    private ImageProcessor $processor;

    protected function setUp(): void
    {
        if (!function_exists('imagewebp')) {
            self::markTestSkipped('Extension GD avec WebP requise (extension=gd).');
        }

        $this->workDir = sys_get_temp_dir() . '/rimco-media-' . bin2hex(random_bytes(4));
        mkdir($this->workDir . '/out', 0775, true);
        $this->processor = new ImageProcessor($this->workDir . '/out', '/media', [400, 800, 1200, 1920], 80, 40_000_000);
    }

    protected function tearDown(): void
    {
        if (!isset($this->workDir) || !is_dir($this->workDir)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->workDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->workDir);
    }

    #[Test]
    public function itGeneratesWebpVariantsWithoutUpscaling(): void
    {
        $source = $this->createJpeg(1000, 600);
        $result = $this->processor->process($source);

        self::assertSame([400, 800, 1000], $result->variants);
        self::assertSame(1000, $result->width);
        self::assertSame(600, $result->height);
        self::assertStringStartsWith('data:image/webp;base64,', $result->lqip);

        foreach ($result->variants as $width) {
            $file = sprintf('%s/out/%s/%s/%d.webp', $this->workDir, substr($result->hash, 0, 2), $result->hash, $width);
            self::assertFileExists($file);
            self::assertSame($width, getimagesize($file)[0] ?? null);
        }

        self::assertSame(
            sprintf('/media/%s/%s/800.webp', substr($result->hash, 0, 2), $result->hash),
            $this->processor->url($result->hash, 800),
        );
    }

    #[Test]
    public function itRejectsAFileThatIsNotReallyAnImage(): void
    {
        $fake = $this->workDir . '/photo.jpg';
        file_put_contents($fake, '<?php echo "pirate"; ?>');

        $this->expectException(ValidationException::class);
        $this->processor->process($fake);
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private function createJpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 179, 18, 30));

        $path = $this->workDir . '/source.jpg';
        imagejpeg($image, $path, 90);

        return $path;
    }
}
