<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\PageSize;
use PHPUnit\Framework\TestCase;

final class ImageDocumentOutputTest extends TestCase
{
    public function testOutputIsDeterministicForMultiPageJpegDocument(): void
    {
        $document = new Document();

        $firstPage = $document->addPage();
        $firstPage->drawImage($this->jpegFixturePath(), 50, 680, 120, 60);
        $firstPage->drawText('Image page', 50, 760, 14);

        $secondPage = $document->addPage(new PageSize(300.0, 500.0));
        $secondPage->drawImage($this->jpegFixturePath(), 30, 320, 180, 90);
        $secondPage->drawLine(30, 300, 240, 300, 2.5);

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertSame('c970611bfae9b34e59cb4fe03cadbe5c20f23b7af1faadf82781219b21b8ea01', hash('sha256', $output));
        self::assertStringContainsString('/Subtype /Image', $output);
        self::assertStringContainsString('/Filter /DCTDecode', $output);
        self::assertStringContainsString('/XObject << /Im1 9 0 R >>', $output);
    }

    public function testOutputIsDeterministicForMultiPagePngDocument(): void
    {
        $document = new Document();

        $firstPage = $document->addPage();
        $firstPage->drawImage($this->rgbPngFixturePath(), 50, 680, 120, 60);
        $firstPage->drawText('PNG page', 50, 760, 14);

        $secondPage = $document->addPage(new PageSize(300.0, 500.0));
        $secondPage->drawImage($this->rgbPngFixturePath(), 30, 320, 180, 90);
        $secondPage->drawLine(30, 300, 240, 300, 2.5);

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertStringContainsString('/Subtype /Image', $output);
        self::assertStringContainsString('/Filter /FlateDecode', $output);
        self::assertStringContainsString('/DecodeParms << /Predictor 15 /Colors 3 /BitsPerComponent 8 /Columns 2 >>', $output);
        self::assertStringContainsString('/XObject << /Im1 9 0 R >>', $output);
    }

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }

    private function rgbPngFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample_rgb.png';
    }
}
