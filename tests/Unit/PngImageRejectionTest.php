<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\InvalidImageException;
use Kalle\Pdf\Exception\UnsupportedImageException;
use Kalle\Pdf\Tests\Support\PdfImageStreams;
use Kalle\Pdf\Tests\Support\PngFixture;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class PngImageRejectionTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            @unlink($path);
        }
    }

    public function testAnimatedPngIsStillRejectedClearly(): void
    {
        $png = PngFixture::build(2, 1, 8, 3, [pack('C*', 0, 0)], [
            'palette' => "\x33\x66\xCC",
            'extraChunks' => ['acTL' => pack('NNN', 0, 1, 0)],
        ]);

        $this->assertRejected($png, UnsupportedImageException::class, 'Animated PNG is not supported in this alpha.');
    }

    public function testMalformedPngsAreRejectedClearly(): void
    {
        $rgb = PngFixture::build(2, 1, 8, 2, PngFixture::rows8([[1, 2, 3, 4, 5, 6]]));
        $invalidColorType = $rgb;
        $invalidColorType[25] = chr(5);

        $gray = PngFixture::build(2, 1, 8, 0, [pack('C*', 1, 2)], ['transparency' => pack('n', 10)]);
        $imageDataOffset = (int) strpos($gray, 'IDAT') - 4;

        $threeRows = PngFixture::rows8([
            [1, 2, 3, 4, 5, 6, 7, 8],
            [9, 10, 11, 12, 13, 14, 15, 16],
            [17, 18, 19, 20, 21, 22, 23, 24],
        ]);

        $cases = [
            'palette without PLTE' => [
                PngFixture::build(2, 1, 8, 3, [pack('C*', 0, 0)]),
                'PNG palette is missing or invalid for an indexed image',
            ],
            'transparency on an alpha image' => [
                PngFixture::build(2, 1, 8, 6, PngFixture::rows8([[1, 2, 3, 4, 5, 6, 7, 8]]), ['transparency' => pack('n*', 1, 2, 3)]),
                'PNG transparency chunk is not valid for color type 6',
            ],
            'wrong transparency length' => [
                PngFixture::build(2, 1, 8, 0, [pack('C*', 1, 2)], ['transparency' => "\x01"]),
                'PNG transparency chunk is not valid for color type 0',
            ],
            'more transparency entries than palette entries' => [
                PngFixture::build(2, 1, 8, 3, [pack('C*', 0, 1)], [
                    'palette' => pack('C*', 1, 2, 3, 4, 5, 6),
                    'transparency' => pack('C*', 1, 2, 3),
                ]),
                'PNG transparency chunk is not valid for color type 3',
            ],
            'palette after image data' => [
                substr($rgb, 0, -12) . PngFixture::chunk('PLTE', "\x01\x02\x03") . substr($rgb, -12),
                'PNG PLTE chunk appears after image data',
            ],
            'duplicate transparency chunk' => [
                substr($gray, 0, $imageDataOffset) . PngFixture::chunk('tRNS', pack('n', 5)) . substr($gray, $imageDataOffset),
                'PNG contains multiple tRNS chunks',
            ],
            'truncated image data' => [
                PngFixture::build(2, 3, 8, 6, $threeRows, ['rawIdat' => self::compressed("\0" . $threeRows[0] . "\0" . $threeRows[1])]),
                'PNG image data is truncated',
            ],
            'corrupt image data' => [
                PngFixture::build(2, 1, 8, 6, [$threeRows[0]], ['rawIdat' => 'this is not a zlib stream']),
                'PNG image data is corrupt',
            ],
            'unknown row filter' => [
                PngFixture::build(2, 1, 8, 6, [$threeRows[0]], ['rawIdat' => self::compressed("\x05" . $threeRows[0])]),
                'PNG row filter type 5 is invalid.',
            ],
            'invalid interlace method' => [
                PngFixture::build(2, 1, 8, 6, [$threeRows[0]], ['interlaceMethod' => 2]),
                'PNG interlace method 2 is invalid',
            ],
            'invalid bit depth' => [
                PngFixture::build(2, 1, 16, 3, [pack('C*', 0, 0)]),
                'PNG bit depth 16 is invalid for color type 3',
            ],
            'invalid color type' => [
                $invalidColorType,
                'PNG color type 5 is invalid',
            ],
            'palette index out of range' => [
                PngFixture::build(2, 1, 8, 3, [pack('C*', 0, 5)], ['palette' => "\x01\x02\x03", 'transparency' => "\x40"]),
                'PNG palette index 5 is out of range',
            ],
            'sub-byte palette index out of range' => [
                PngFixture::build(5, 1, 2, 3, [PngFixture::packBits([0, 1, 2, 0, 1], 2)], [
                    'palette' => "\x01\x02\x03\x04\x05\x06",
                    'transparency' => "\x40",
                ]),
                'PNG palette index 2 is out of range',
            ],
        ];

        foreach ($cases as $label => [$png, $message]) {
            $this->assertRejected($png, InvalidImageException::class, $message, $label);
        }
    }

    public function testSoftMaskSurvivesSameLibraryAppend(): void
    {
        $path = $this->temporaryFile(PngFixture::build(2, 1, 8, 6, PngFixture::rows8([[1, 2, 3, 0, 4, 5, 6, 255]])), 'appended');

        $source = new Document();
        $source->addPage()->drawImage($path, 10, 20, 100, 50);
        $target = new Document();
        $target->addPage();
        $target->appendDocument($source);

        $images = PdfImageStreams::extract($target->output());

        self::assertCount(2, $images);
        self::assertMatchesRegularExpression('~/SMask \d+ 0 R~', $images[0]['dictionary']);
        self::assertSame("\0\x01\x02\x03\x04\x05\x06", PdfImageStreams::inflate($images[0]['data']));
        self::assertSame("\0\xFF", PdfImageStreams::inflate($images[1]['data']));
    }

    public function testAlphaPngIsDecodedOnceAndReusedAcrossPlacements(): void
    {
        $path = $this->temporaryFile(PngFixture::build(2, 1, 8, 6, PngFixture::rows8([[1, 2, 3, 0, 4, 5, 6, 255]])), 'reused');

        $document = new Document();
        $page = $document->addPage();
        $page->drawImage($path, 10, 20, 100, 50);
        $page->drawImage($path, 20, 80, 120, 60);
        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertCount(1, $document->imageAssetStore()->images());
        self::assertSame(2, substr_count($output, '/Subtype /Image'));
        self::assertSame(1, substr_count($output, '/SMask'));
        self::assertSame(2, substr_count($output, '/Im1 Do'));
    }

    /** @param class-string<Throwable> $exceptionClass */
    private function assertRejected(string $png, string $exceptionClass, string $message, string $label = ''): void
    {
        $exception = null;

        try {
            (new Document())->addPage()->drawImage($this->temporaryFile($png, 'rejected'), 10, 20, 100, 50);
        } catch (Throwable $caught) {
            $exception = $caught;
        }

        $label = $label === '' ? $message : $label . ': ' . $message;

        self::assertNotNull($exception, 'The PNG was accepted. ' . $label);
        self::assertInstanceOf($exceptionClass, $exception, $label);
        self::assertStringContainsString($message, $exception->getMessage(), $label);
    }

    private static function compressed(string $data): string
    {
        $compressed = gzcompress($data, 9);

        if ($compressed === false) {
            throw new RuntimeException('Unable to compress the PNG image data.');
        }

        return $compressed;
    }

    private function temporaryFile(string $content, string $label): string
    {
        $path = sys_get_temp_dir() . '/kalle-pdf-' . $label . '-' . bin2hex(random_bytes(8)) . '.png';
        file_put_contents($path, $content);
        $this->temporaryFiles[] = $path;

        return $path;
    }
}
