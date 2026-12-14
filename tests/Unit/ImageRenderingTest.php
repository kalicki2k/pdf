<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\InvalidImageException;
use Kalle\Pdf\Exception\UnsupportedImageException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\PageSize;
use PHPUnit\Framework\TestCase;

final class ImageRenderingTest extends TestCase
{
    public function testJpegImageObjectAndResourceAreSerializedCorrectly(): void
    {
        $document = new Document();
        $document->addPage()->drawImage($this->jpegFixturePath(), 10, 20, 100, 50);

        $output = $document->output();

        self::assertStringContainsString('/Subtype /Image', $output);
        self::assertStringContainsString('/Filter /DCTDecode', $output);
        self::assertStringContainsString('/Width 2 /Height 1', $output);
        self::assertStringContainsString('/ColorSpace /DeviceRGB', $output);
        self::assertMatchesRegularExpression('/\/Resources << \/XObject << \/Im1 \d+ 0 R >> >>/', $output);
        self::assertStringContainsString("q\n100 0 0 50 10 20 cm\n/Im1 Do\nQ", $output);
    }

    public function testSupportedRgbPngIsSerializedAsFlateDecodedImageObject(): void
    {
        $document = new Document();
        $document->addPage()->drawImage($this->rgbPngFixturePath(), 10, 20, 100, 50);

        $output = $document->output();

        self::assertStringContainsString('/Subtype /Image', $output);
        self::assertStringContainsString('/Filter /FlateDecode', $output);
        self::assertStringContainsString('/DecodeParms << /Predictor 15 /Colors 3 /BitsPerComponent 8 /Columns 2 >>', $output);
        self::assertStringContainsString('/Width 2 /Height 1', $output);
        self::assertStringContainsString('/ColorSpace /DeviceRGB', $output);
        self::assertStringContainsString("q\n100 0 0 50 10 20 cm\n/Im1 Do\nQ", $output);
    }

    public function testSupportedGrayscalePngIsSerializedCorrectly(): void
    {
        $document = new Document();
        $document->addPage()->drawImage($this->grayPngFixturePath(), 15, 25, 80, 40);

        $output = $document->output();

        self::assertStringContainsString('/Filter /FlateDecode', $output);
        self::assertStringContainsString('/DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns 2 >>', $output);
        self::assertStringContainsString('/ColorSpace /DeviceGray', $output);
    }

    public function testSameJpegIsReusedAcrossMultiplePagesDeterministically(): void
    {
        $document = new Document();
        $document->addPage()->drawImage($this->jpegFixturePath(), 10, 20, 100, 50);
        $document->addPage(new PageSize(300.0, 500.0))->drawImage($this->jpegFixturePath(), 20, 30, 120, 60);

        $firstOutput = $document->output();
        $secondOutput = $document->output();

        self::assertSame($firstOutput, $secondOutput);
        self::assertCount(1, $document->imageAssetStore()->images());
        self::assertSame(1, substr_count($firstOutput, '/Subtype /Image'));
        self::assertSame(2, substr_count($firstOutput, '/XObject << /Im1 7 0 R >>'));
        self::assertStringContainsString("q\n100 0 0 50 10 20 cm\n/Im1 Do\nQ", $firstOutput);
        self::assertStringContainsString("q\n120 0 0 60 20 30 cm\n/Im1 Do\nQ", $firstOutput);
        self::assertStringContainsString('/MediaBox [0 0 300 500]', $firstOutput);
    }

    public function testSameJpegIsReusedAcrossRepeatedPlacementsOnOnePage(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawImage($this->jpegFixturePath(), 10, 20, 100, 50);
        $page->drawImage($this->jpegFixturePath(), 20, 80, 120, 60);

        $output = $document->output();

        self::assertCount(1, $document->imageAssetStore()->images());
        self::assertSame(1, substr_count($output, '/Subtype /Image'));
        self::assertSame(2, substr_count($output, '/Im1 Do'));
    }

    public function testIdenticalImageContentCanBeReusedAcrossDifferentPaths(): void
    {
        $document = new Document();
        $copyPath = $this->copyFixtureToTemporaryFile('sample-copy.jpg', $this->jpegFixturePath());

        try {
            $page = $document->addPage();
            $page->drawImage($this->jpegFixturePath(), 10, 20, 100, 50);
            $page->drawImage($copyPath, 20, 80, 120, 60);

            $output = $document->output();

            self::assertCount(1, $document->imageAssetStore()->images());
            self::assertSame(1, substr_count($output, '/Subtype /Image'));
            self::assertSame(2, substr_count($output, '/Im1 Do'));
        } finally {
            @unlink($copyPath);
        }
    }

    public function testImageCanCoexistWithTextAndVectorOperationsInOrder(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Before image', 50, 780);
        $page->drawImage($this->jpegFixturePath(), 50, 650, 120, 60);
        $page->drawLine(50, 640, 180, 640, 2.0);

        $output = $document->output();

        $textPosition = strpos($output, '(Before image) Tj');
        $imagePosition = strpos($output, "/Im1 Do");
        $linePosition = strpos($output, "50 640 m\n180 640 l\nS");

        self::assertNotFalse($textPosition);
        self::assertNotFalse($imagePosition);
        self::assertNotFalse($linePosition);
        self::assertLessThan($imagePosition, $textPosition);
        self::assertLessThan($linePosition, $imagePosition);
    }

    public function testDrawImageRejectsInvalidFilePath(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(InvalidImageException::class);
        $this->expectExceptionMessage('Image file not found');

        $page->drawImage(__DIR__ . '/../Fixtures/images/missing.jpg', 10, 20, 100, 50);
    }

    public function testDrawImageRejectsEmptyPath(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(InvalidImageException::class);
        $this->expectExceptionMessage('Image path must not be empty.');

        $page->drawImage('', 10, 20, 100, 50);
    }

    public function testDrawImageRejectsUnsupportedFormatsClearly(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(UnsupportedImageException::class);
        $this->expectExceptionMessage('Only JPEG and PNG images are supported in this alpha.');

        $page->drawImage(__DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf', 10, 20, 100, 50);
    }

    public function testPalettePngIsSerializedAsIndexedImageWithItsOriginalData(): void
    {
        $document = new Document();
        $document->addPage()->drawImage($this->palettePngFixturePath(), 10, 20, 100, 50);

        $output = $document->output();

        self::assertSame(1, substr_count($output, '/Subtype /Image'));
        self::assertStringNotContainsString('/SMask', $output);
        self::assertStringContainsString(
            '/ColorSpace [/Indexed /DeviceRGB 0 <3366CC>] /BitsPerComponent 8 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns 2 >>',
            $output
        );
    }

    public function testAlphaPngIsSerializedWithASeparateSoftMask(): void
    {
        $document = new Document();
        $document->addPage()->drawImage($this->alphaPngFixturePath(), 10, 20, 100, 50);

        $output = $document->output();

        self::assertSame(2, substr_count($output, '/Subtype /Image'));
        self::assertMatchesRegularExpression(
            '~/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 3 /BitsPerComponent 8 /Columns 2 >> /SMask \d+ 0 R~',
            $output
        );
        self::assertMatchesRegularExpression(
            '~/Width 2 /Height 1 /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length \d+\s*>>~',
            $output
        );
    }

    public function testInterlacedPngIsDecodedIntoARegularImageObject(): void
    {
        $document = new Document();
        $document->addPage()->drawImage($this->interlacedPngFixturePath(), 10, 20, 100, 50);

        $output = $document->output();

        self::assertSame(1, substr_count($output, '/Subtype /Image'));
        self::assertStringNotContainsString('/SMask', $output);
        self::assertMatchesRegularExpression(
            '~/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode '
            . '/DecodeParms << /Predictor 15 /Colors 3 /BitsPerComponent 8 /Columns 2 >> /Length \d+~',
            $output
        );
    }

    public function testDrawImageRejectsInvalidDimensions(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Image height must be a positive finite number in PDF points.');

        $page->drawImage($this->jpegFixturePath(), 10, 20, 100, 0.0);
    }

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }

    private function rgbPngFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample_rgb.png';
    }

    private function grayPngFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample_gray.png';
    }

    private function palettePngFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/palette.png';
    }

    private function alphaPngFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/alpha.png';
    }

    private function interlacedPngFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/interlaced.png';
    }

    private function copyFixtureToTemporaryFile(string $filename, string $sourcePath): string
    {
        $targetPath = sys_get_temp_dir() . '/kalle-pdf-' . $filename;
        copy($sourcePath, $targetPath);

        return $targetPath;
    }
}
