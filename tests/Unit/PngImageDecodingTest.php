<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Tests\Support\PdfImageStreams;
use Kalle\Pdf\Tests\Support\PngFixture;
use PHPUnit\Framework\TestCase;

final class PngImageDecodingTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/images';

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            @unlink($path);
        }
    }

    public function testRgbaPngIsEmbeddedWithASeparateSoftMask(): void
    {
        $images = PdfImageStreams::extract($this->render(PngFixture::build(2, 2, 8, 6, PngFixture::rows8([
            [255, 0, 0, 255, 0, 255, 0, 128],
            [0, 0, 255, 64, 255, 255, 255, 0],
        ]))));

        self::assertCount(2, $images);
        [$color, $mask] = $images;

        self::assertMatchesRegularExpression(
            '~/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 3 /BitsPerComponent 8 /Columns 2 >> /SMask \d+ 0 R~',
            $color['dictionary']
        );
        self::assertSame(
            "\0" . pack('C*', 255, 0, 0, 0, 255, 0) . "\0" . pack('C*', 0, 0, 255, 255, 255, 255),
            PdfImageStreams::inflate($color['data'])
        );
        self::assertMatchesRegularExpression(
            '~/Width 2 /Height 2 /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length \d+\s*$~',
            $mask['dictionary']
        );
        self::assertSame(pack('C*', 255, 128, 64, 0), PdfImageStreams::inflate($mask['data']));
    }

    public function testGrayAlphaPngKeepsGrayColorAndSeparatesAlpha(): void
    {
        [$color, $mask] = PdfImageStreams::extract($this->render(PngFixture::build(2, 2, 8, 4, PngFixture::rows8([
            [10, 255, 30, 128],
            [20, 0, 40, 200],
        ]))));

        self::assertMatchesRegularExpression(
            '~/ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns 2 >> /SMask \d+ 0 R~',
            $color['dictionary']
        );
        self::assertSame("\0\x0A\x1E\0\x14\x28", PdfImageStreams::inflate($color['data']));
        self::assertSame("\xFF\x80\0\xC8", PdfImageStreams::inflate($mask['data']));
    }

    public function testSixteenBitAlphaPngKeepsSixteenBitColorAndTheHighAlphaByte(): void
    {
        [$color, $mask] = PdfImageStreams::extract($this->render(PngFixture::build(2, 1, 16, 6, PngFixture::rows16([
            [0xAB12, 0x34CD, 0x56EF, 0x8077, 0x0001, 0xFFFF, 0x8000, 0x7F00],
        ]))));

        self::assertMatchesRegularExpression(
            '~/ColorSpace /DeviceRGB /BitsPerComponent 16 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 3 /BitsPerComponent 16 /Columns 2 >> /SMask \d+ 0 R~',
            $color['dictionary']
        );
        self::assertSame(
            "\0" . pack('n*', 0xAB12, 0x34CD, 0x56EF, 0x0001, 0xFFFF, 0x8000),
            PdfImageStreams::inflate($color['data'])
        );
        self::assertSame(pack('C*', 0x80, 0x7F), PdfImageStreams::inflate($mask['data']));
    }

    public function testFourBitGrayAlphaPngIsExpandedToEightBit(): void
    {
        [$color, $mask] = PdfImageStreams::extract($this->render(PngFixture::build(
            3,
            1,
            4,
            4,
            [PngFixture::packBits([0xF, 0x0, 0x8, 0xF, 0x0, 0x4], 4)]
        )));

        self::assertMatchesRegularExpression(
            '~/ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns 3 >> /SMask \d+ 0 R~',
            $color['dictionary']
        );
        self::assertSame("\0" . pack('C*', 255, 136, 0), PdfImageStreams::inflate($color['data']));
        self::assertSame(pack('C*', 0, 255, 68), PdfImageStreams::inflate($mask['data']));
    }

    public function testPalettePngIsEmbeddedAsIndexedImageWithItsOriginalData(): void
    {
        $png = (string) file_get_contents(self::FIXTURES . '/palette.png');
        $images = PdfImageStreams::extract($this->render($png));

        self::assertCount(1, $images);
        self::assertStringContainsString(
            '/ColorSpace [/Indexed /DeviceRGB 0 <3366CC>] /BitsPerComponent 8 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns 2 >>',
            $images[0]['dictionary']
        );
        self::assertSame(PngFixture::idatOf($png), $images[0]['data']);
    }

    public function testOneBitPalettePngWithAncillaryChunksIsEmbeddedAsIndexedImage(): void
    {
        $png = (string) file_get_contents(self::FIXTURES . '/palette_1bit.png');
        $images = PdfImageStreams::extract($this->render($png));

        self::assertCount(1, $images);
        self::assertStringContainsString(
            '/ColorSpace [/Indexed /DeviceRGB 1 <3366CCFFFFFF>] /BitsPerComponent 1 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 1 /Columns 2 >>',
            $images[0]['dictionary']
        );
        self::assertSame(PngFixture::idatOf($png), $images[0]['data']);
    }

    public function testPaletteTransparencyBecomesASoftMaskWhileTheColorDataIsPassedThrough(): void
    {
        $png = PngFixture::build(4, 1, 8, 3, [pack('C*', 0, 1, 2, 1)], [
            'palette' => pack('C*', 255, 0, 0, 0, 255, 0, 0, 0, 255),
            'transparency' => pack('C*', 128, 0),
        ]);
        [$color, $mask] = PdfImageStreams::extract($this->render($png));

        self::assertStringContainsString(
            '/ColorSpace [/Indexed /DeviceRGB 2 <FF000000FF000000FF>] /BitsPerComponent 8 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns 4 >> /SMask',
            $color['dictionary']
        );
        self::assertSame(PngFixture::idatOf($png), $color['data']);
        self::assertSame(pack('C*', 128, 0, 255, 0), PdfImageStreams::inflate($mask['data']));
    }

    public function testTwoBitPalettePngWithTransparencyIsDecoded(): void
    {
        $png = PngFixture::build(5, 1, 2, 3, [PngFixture::packBits([0, 1, 2, 3, 1], 2)], [
            'palette' => pack('C*', 0, 0, 0, 64, 64, 64, 128, 128, 128, 255, 255, 255),
            'transparency' => pack('C*', 10, 20, 30),
        ]);
        [$color, $mask] = PdfImageStreams::extract($this->render($png));

        self::assertStringContainsString(
            '/BitsPerComponent 2 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 2 /Columns 5 >> /SMask',
            $color['dictionary']
        );
        self::assertSame(PngFixture::idatOf($png), $color['data']);
        self::assertSame(pack('C*', 10, 20, 30, 255, 20), PdfImageStreams::inflate($mask['data']));
    }

    public function testOneBitGrayscalePngIsPassedThrough(): void
    {
        $png = PngFixture::build(9, 1, 1, 0, [PngFixture::packBits([1, 0, 1, 1, 0, 0, 1, 0, 1], 1)]);
        $images = PdfImageStreams::extract($this->render($png));

        self::assertCount(1, $images);
        self::assertStringContainsString(
            '/ColorSpace /DeviceGray /BitsPerComponent 1 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 1 /Columns 9 >>',
            $images[0]['dictionary']
        );
        self::assertSame(PngFixture::idatOf($png), $images[0]['data']);
    }

    public function testSixteenBitGrayscaleAndRgbPngsArePassedThrough(): void
    {
        $gray = PngFixture::build(2, 1, 16, 0, PngFixture::rows16([[0x1234, 0xABCD]]));
        $rgb = PngFixture::build(2, 1, 16, 2, PngFixture::rows16([[0x1234, 0x5678, 0x9ABC, 0, 0, 0xFFFF]]));

        $document = new Document();
        $document->addPage()->drawImage($this->temporaryFile($gray, 'gray16'), 10, 20, 100, 50);
        $document->addPage()->drawImage($this->temporaryFile($rgb, 'rgb16'), 10, 20, 100, 50);
        [$grayImage, $rgbImage] = PdfImageStreams::extract($document->output());

        self::assertStringContainsString(
            '/ColorSpace /DeviceGray /BitsPerComponent 16 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 16 /Columns 2 >>',
            $grayImage['dictionary']
        );
        self::assertSame(PngFixture::idatOf($gray), $grayImage['data']);
        self::assertStringContainsString(
            '/ColorSpace /DeviceRGB /BitsPerComponent 16 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 3 /BitsPerComponent 16 /Columns 2 >>',
            $rgbImage['dictionary']
        );
        self::assertSame(PngFixture::idatOf($rgb), $rgbImage['data']);
    }

    public function testGrayscaleTransparencyBecomesABinarySoftMask(): void
    {
        $eightBit = PngFixture::build(4, 1, 8, 0, [pack('C*', 10, 20, 10, 7)], ['transparency' => pack('n', 10)]);
        [$color, $mask] = PdfImageStreams::extract($this->render($eightBit));

        self::assertSame(PngFixture::idatOf($eightBit), $color['data']);
        self::assertSame("\0\xFF\0\xFF", PdfImageStreams::inflate($mask['data']));

        $sixteenBit = PngFixture::build(3, 1, 16, 0, PngFixture::rows16([[0x0102, 0xFFFF, 0x0102]]), [
            'transparency' => pack('n', 0x0102),
        ]);
        [, $mask] = PdfImageStreams::extract($this->render($sixteenBit));

        self::assertSame("\0\xFF\0", PdfImageStreams::inflate($mask['data']));

        $twoBit = PngFixture::build(5, 1, 2, 0, [PngFixture::packBits([0, 1, 2, 3, 1], 2)], [
            'transparency' => pack('n', 1),
        ]);
        [, $mask] = PdfImageStreams::extract($this->render($twoBit));

        self::assertSame("\xFF\0\xFF\xFF\0", PdfImageStreams::inflate($mask['data']));
    }

    public function testRgbTransparencyBecomesABinarySoftMask(): void
    {
        $png = PngFixture::build(2, 1, 8, 2, PngFixture::rows8([[1, 2, 3, 1, 2, 4]]), [
            'transparency' => pack('n*', 1, 2, 3),
        ]);
        [$color, $mask] = PdfImageStreams::extract($this->render($png));

        self::assertSame(PngFixture::idatOf($png), $color['data']);
        self::assertSame("\0\xFF", PdfImageStreams::inflate($mask['data']));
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
        $document->addPage()->drawImage($this->temporaryFile($png, 'decoded'), 10, 20, 100, 50);

        return $document->output();
    }
}
