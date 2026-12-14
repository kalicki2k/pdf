<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Tests\Support\PdfImageStreams;
use Kalle\Pdf\Tests\Support\PngFixture;
use PHPUnit\Framework\TestCase;

final class PngInterlacingTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            @unlink($path);
        }
    }

    public function testInterlacedRgbPngIsDecodedToTheOriginalRows(): void
    {
        $rows = PngFixture::rows8(self::sampleRows(13, 9, static fn (int $x, int $y): array => [$x, $y, $x + $y]));

        $images = PdfImageStreams::extract($this->render(PngFixture::build(13, 9, 8, 2, $rows, [
            'interlace' => true,
            'filters' => [0, 1, 2, 3, 4, 3, 4, 1, 2, 0, 4, 4, 1, 1, 2, 2, 3, 3, 0, 1, 2, 3, 4],
        ])));

        self::assertCount(1, $images);
        self::assertSame("\0" . implode("\0", $rows), PdfImageStreams::inflate($images[0]['data']));
    }

    public function testInterlacedRgbaPngIsDecodedToTheOriginalColorAndAlpha(): void
    {
        $samples = self::sampleRows(13, 9, static fn (int $x, int $y): array => [$x, $y, $x + $y, ($x * 16) % 256]);

        [$color, $mask] = PdfImageStreams::extract($this->render(PngFixture::build(13, 9, 8, 6, PngFixture::rows8($samples), [
            'interlace' => true,
            'filters' => [4, 4, 4, 2, 2, 2, 1, 1, 1, 3, 3, 3, 0, 0, 0, 4, 1, 2, 3, 0, 4, 2, 1],
        ])));

        self::assertSame("\0" . implode("\0", self::colorRowsOf($samples)), PdfImageStreams::inflate($color['data']));
        self::assertSame(self::alphaOf($samples), PdfImageStreams::inflate($mask['data']));
    }

    public function testInterlacedTwoBitPalettePngWithTransparencyIsDecoded(): void
    {
        $alpha = [0, 64, 128, 255];
        $indices = self::sampleRows(13, 9, static fn (int $x, int $y): array => [($x + $y) % 4]);
        $rows = array_map(static fn (array $row): string => PngFixture::packBits($row, 2), $indices);

        [$color, $mask] = PdfImageStreams::extract($this->render(PngFixture::build(13, 9, 2, 3, $rows, [
            'interlace' => true,
            'filters' => [1, 2, 3, 4, 0, 1, 2, 3, 4, 0, 1, 2, 3, 4, 0, 1, 2, 3, 4, 0, 1, 2, 3],
            'palette' => pack('C*', 0, 0, 0, 64, 64, 64, 128, 128, 128, 255, 255, 255),
            'transparency' => pack('C*', 0, 64, 128, 255),
        ])));

        self::assertSame("\0" . implode("\0", $rows), PdfImageStreams::inflate($color['data']));
        self::assertSame(self::paletteAlphaOf($indices, $alpha), PdfImageStreams::inflate($mask['data']));
    }

    public function testInterlacedImagesWithEmptyPassesMatchTheirProgressiveCounterparts(): void
    {
        foreach ([[1, 1], [3, 2], [8, 1], [1, 5], [7, 9], [9, 7], [2, 3]] as [$width, $height]) {
            $samples = self::sampleRows($width, $height, static fn (int $x, int $y): array => [$x * 7, $y * 11, 99, ($x * $y) % 256]);
            $options = ['filters' => array_map(static fn (int $scanline): int => $scanline % 5, range(0, $width * $height + 6))];
            $label = $width . 'x' . $height;

            $progressive = PdfImageStreams::extract($this->render(PngFixture::build($width, $height, 8, 6, PngFixture::rows8($samples), $options)));
            $interlaced = PdfImageStreams::extract($this->render(PngFixture::build(
                $width,
                $height,
                8,
                6,
                PngFixture::rows8($samples),
                $options + ['interlace' => true]
            )));

            self::assertCount(2, $interlaced, $label);
            self::assertSame(PdfImageStreams::inflate($progressive[0]['data']), PdfImageStreams::inflate($interlaced[0]['data']), 'color ' . $label);
            self::assertSame(PdfImageStreams::inflate($progressive[1]['data']), PdfImageStreams::inflate($interlaced[1]['data']), 'alpha ' . $label);
        }
    }

    public function testAllRowFiltersAreDecodedToTheOriginalPixels(): void
    {
        $samples = self::sampleRows(5, 5, static fn (int $x, int $y): array => [$x * 13, $y * 7, ($x * $y) % 256, 255 - $x * 20]);

        [$color, $mask] = PdfImageStreams::extract($this->render(PngFixture::build(5, 5, 8, 6, PngFixture::rows8($samples), [
            'filters' => [1, 2, 3, 4, 4, 3, 2, 1, 0, 4, 4, 4, 4, 4, 1, 1, 2, 2, 3, 3, 0, 2, 4, 1, 3],
        ])));

        self::assertSame("\0" . implode("\0", self::colorRowsOf($samples)), PdfImageStreams::inflate($color['data']));
        self::assertSame(self::alphaOf($samples), PdfImageStreams::inflate($mask['data']));
    }

    public function testSubByteFilteredRowsAreDecodedToTheOriginalPixels(): void
    {
        $indices = self::sampleRows(11, 6, static fn (int $x, int $y): array => [($x * 3 + $y) % 4]);
        $rows = array_map(static fn (array $row): string => PngFixture::packBits($row, 2), $indices);
        $png = PngFixture::build(11, 6, 2, 3, $rows, [
            'filters' => [1, 2, 3, 4, 1, 2, 3, 4, 2, 2, 4, 4, 1, 3, 1, 3, 0, 0, 2, 3, 4, 1, 1, 2, 2, 3, 3, 4, 4],
            'palette' => pack('C*', 0, 0, 0, 64, 64, 64, 128, 128, 128, 255, 255, 255),
            'transparency' => pack('C*', 200, 100, 50, 25),
        ]);

        [$color, $mask] = PdfImageStreams::extract($this->render($png));

        self::assertSame(PngFixture::idatOf($png), $color['data']);
        self::assertSame(self::paletteAlphaOf($indices, [200, 100, 50, 25]), PdfImageStreams::inflate($mask['data']));
    }

    public function testImageDataSplitAcrossManyChunksDecodesToTheSameDocument(): void
    {
        $samples = self::sampleRows(6, 4, static fn (int $x, int $y): array => [$x * 20, $y * 30, 127, ($x + $y) % 256]);
        $options = ['filters' => [1, 2, 3, 4, 4, 3, 2, 1, 0, 4, 4, 4, 1, 2, 3, 0, 1, 2, 3, 4, 0, 0, 0, 0]];

        self::assertSame(
            $this->render(PngFixture::build(6, 4, 8, 6, PngFixture::rows8($samples), $options)),
            $this->render(PngFixture::build(6, 4, 8, 6, PngFixture::rows8($samples), $options + ['idatChunkSize' => 3]))
        );
    }

    /**
     * @param callable(int, int): list<int> $pixel
     * @return list<list<int>>
     */
    private static function sampleRows(int $width, int $height, callable $pixel): array
    {
        $rows = [];

        for ($y = 0; $y < $height; $y++) {
            $row = [];

            for ($x = 0; $x < $width; $x++) {
                $row = [...$row, ...$pixel($x, $y)];
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param list<list<int>> $samples RGBA samples
     * @return list<string>
     */
    private static function colorRowsOf(array $samples): array
    {
        $rows = [];

        foreach ($samples as $row) {
            $color = [];

            for ($i = 0; $i < count($row); $i += 4) {
                $color = [...$color, $row[$i], $row[$i + 1], $row[$i + 2]];
            }

            $rows[] = pack('C*', ...$color);
        }

        return $rows;
    }

    /**
     * @param list<list<int>> $samples RGBA samples
     */
    private static function alphaOf(array $samples): string
    {
        $mask = '';

        foreach ($samples as $row) {
            for ($i = 3; $i < count($row); $i += 4) {
                $mask .= chr($row[$i] & 0xFF);
            }
        }

        return $mask;
    }

    /**
     * @param list<list<int>> $indices palette index per pixel
     * @param list<int> $alpha
     */
    private static function paletteAlphaOf(array $indices, array $alpha): string
    {
        $mask = '';

        foreach ($indices as $row) {
            $mask .= pack('C*', ...array_map(static fn (int $index): int => $alpha[$index], $row));
        }

        return $mask;
    }

    private function temporaryFile(string $content, string $label): string
    {
        $path = sys_get_temp_dir() . '/kalle-pdf-' . $label . '-' . bin2hex(random_bytes(8)) . '.png';
        file_put_contents($path, $content);
        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function render(string $png): string
    {
        $document = new Document();
        $document->addPage()->drawImage($this->temporaryFile($png, 'interlaced'), 10, 20, 100, 50);

        return $document->output();
    }
}
