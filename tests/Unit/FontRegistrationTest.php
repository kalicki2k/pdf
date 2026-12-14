<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\InvalidFontException;
use Kalle\Pdf\Exception\UnsupportedFontException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Font;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class FontRegistrationTest extends TestCase
{
    public function testRegisterFontReturnsTypedFontHandleAndLoadsAssetOnce(): void
    {
        $document = new Document();

        $first = $document->registerFont($this->ttfFixturePath());
        $second = $document->registerFont($this->ttfFixturePath());

        self::assertInstanceOf(Font::class, $first);
        self::assertInstanceOf(Font::class, $second);
        self::assertCount(1, $document->fontAssetStore()->fonts());
    }

    public function testRegisterFontRejectsMissingPathClearly(): void
    {
        $document = new Document();

        $this->expectException(InvalidFontException::class);
        $this->expectExceptionMessage('Font file not found');

        $document->registerFont(__DIR__ . '/../Fixtures/fonts/missing.ttf');
    }

    public function testRegisterFontRejectsUnsupportedFormatsClearly(): void
    {
        $document = new Document();

        $this->expectException(UnsupportedFontException::class);
        $this->expectExceptionMessage('Only TrueType .ttf fonts are supported');

        $document->registerFont(__DIR__ . '/../Fixtures/images/sample.jpg');
    }

    public function testDrawTextRejectsFontsFromDifferentDocuments(): void
    {
        $firstDocument = new Document();
        $secondDocument = new Document();
        $foreignFont = $firstDocument->registerFont($this->ttfFixturePath());
        $page = $secondDocument->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided font was registered on a different document.');

        $page->drawText('Cross document font', 50, 780, 12.0, TextOptions::withFont($foreignFont));
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
