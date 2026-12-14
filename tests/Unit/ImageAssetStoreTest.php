<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Exception\InvalidImageException;
use Kalle\Pdf\Internal\Image\ImageAssetStore;
use PHPUnit\Framework\TestCase;

final class ImageAssetStoreTest extends TestCase
{
    public function testResolvePathReusesSamePathWithoutCreatingDuplicateAssets(): void
    {
        $store = new ImageAssetStore();

        $first = $store->resolvePath($this->jpegFixturePath());
        $second = $store->resolvePath($this->jpegFixturePath());

        self::assertSame($first->key(), $second->key());
        self::assertCount(1, $store->images());
    }

    public function testResolvePathCanReuseIdenticalContentAcrossDifferentPaths(): void
    {
        $store = new ImageAssetStore();
        $copyPath = $this->copyFixtureToTemporaryFile('store-copy.jpg', $this->jpegFixturePath());

        try {
            $first = $store->resolvePath($this->jpegFixturePath());
            $second = $store->resolvePath($copyPath);

            self::assertSame($first->key(), $second->key());
            self::assertCount(1, $store->images());
        } finally {
            @unlink($copyPath);
        }
    }

    public function testResolvePathStillThrowsForInvalidFiles(): void
    {
        $store = new ImageAssetStore();

        $this->expectException(InvalidImageException::class);
        $this->expectExceptionMessage('Image file not found');

        $store->resolvePath(__DIR__ . '/../Fixtures/images/missing.jpg');
    }

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }

    private function copyFixtureToTemporaryFile(string $filename, string $sourcePath): string
    {
        $targetPath = sys_get_temp_dir() . '/kalle-pdf-' . $filename;
        copy($sourcePath, $targetPath);

        return $targetPath;
    }
}
