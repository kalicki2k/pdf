<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Exception\InvalidFontException;
use Kalle\Pdf\Exception\UnsupportedFontException;
use Kalle\Pdf\Internal\Font\FontAssetStore;
use PHPUnit\Framework\TestCase;

final class FontAssetStoreTest extends TestCase
{
    public function testResolvePathReusesSamePathWithoutCreatingDuplicateAssets(): void
    {
        $store = new FontAssetStore();

        $first = $store->resolvePath($this->ttfFixturePath());
        $second = $store->resolvePath($this->ttfFixturePath());

        self::assertSame($first->key(), $second->key());
        self::assertCount(1, $store->fonts());
    }

    public function testResolvePathCanReuseIdenticalContentAcrossDifferentPaths(): void
    {
        $store = new FontAssetStore();
        $copyPath = $this->copyFixtureToTemporaryFile('store-copy.ttf', $this->ttfFixturePath());

        try {
            $first = $store->resolvePath($this->ttfFixturePath());
            $second = $store->resolvePath($copyPath);

            self::assertSame($first->key(), $second->key());
            self::assertCount(1, $store->fonts());
        } finally {
            @unlink($copyPath);
        }
    }

    public function testResolvePathThrowsForMissingFontFiles(): void
    {
        $store = new FontAssetStore();

        $this->expectException(InvalidFontException::class);
        $this->expectExceptionMessage('Font file not found');

        $store->resolvePath(__DIR__ . '/../Fixtures/fonts/missing.ttf');
    }

    public function testResolvePathRejectsUnsupportedFontFormats(): void
    {
        $store = new FontAssetStore();

        $this->expectException(UnsupportedFontException::class);
        $this->expectExceptionMessage('Only TrueType .ttf fonts are supported');

        $store->resolvePath(__DIR__ . '/../Fixtures/images/sample.jpg');
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }

    private function copyFixtureToTemporaryFile(string $filename, string $sourcePath): string
    {
        $targetPath = sys_get_temp_dir() . '/kalle-pdf-' . $filename;
        copy($sourcePath, $targetPath);

        return $targetPath;
    }
}
