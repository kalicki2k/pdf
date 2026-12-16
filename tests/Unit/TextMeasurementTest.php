<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class TextMeasurementTest extends TestCase
{
    public function testMeasureTextWidthSupportsBuiltInHelvetica(): void
    {
        $document = new Document();

        $helloWidth = $document->measureTextWidth('Hello', 12.0);
        $wideWidth = $document->measureTextWidth('WWW', 12.0);
        $narrowWidth = $document->measureTextWidth('iii', 12.0);

        self::assertEqualsWithDelta(27.336, $helloWidth, 0.0001);
        self::assertGreaterThan($narrowWidth, $wideWidth);
    }

    public function testMeasureTextWidthSupportsEmbeddedTrueTypeFonts(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());

        $firstWidth = $document->measureTextWidth('Hello', 12.0, TextOptions::withFont($font));
        $secondWidth = $document->measureTextWidth('Hello', 12.0, TextOptions::withFont($font));
        $narrowerFontSize = $document->measureTextWidth('Hello', 10.0, TextOptions::withFont($font));

        // The glyphs of the font are 1229 of its 2048 units wide, which is 600.09765625 thousandths of the em.
        self::assertEqualsWithDelta(36.005859375, $firstWidth, 0.0001);
        self::assertSame($firstWidth, $secondWidth);
        self::assertGreaterThan($narrowerFontSize, $firstWidth);
        self::assertCount(1, $document->fontAssetStore()->fonts());
    }

    public function testMeasureTextWidthSupportsUtf8TextForEmbeddedTrueTypeFonts(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());

        $width = $document->measureTextWidth('Łódź', 12.0, TextOptions::withFont($font));

        self::assertGreaterThan(0.0, $width);
        self::assertSame($width, $document->measureTextWidth('Łódź', 12.0, TextOptions::withFont($font)));
    }

    public function testMeasureTextWidthRejectsUnsupportedCharactersClearly(): void
    {
        $document = new Document();

        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage('U+6F22');

        $document->measureTextWidth('Unsupported 漢', 12.0);
    }

    public function testMeasureTextWidthRejectsFontsFromDifferentDocuments(): void
    {
        $firstDocument = new Document();
        $secondDocument = new Document();
        $foreignFont = $firstDocument->registerFont($this->ttfFixturePath());

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided font was registered on a different document.');

        $secondDocument->measureTextWidth('Cross document font', 12.0, TextOptions::withFont($foreignFont));
    }

    public function testMeasureTextWidthRejectsInvalidFontSize(): void
    {
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Font size must be a positive finite number in PDF points.');

        $document->measureTextWidth('Invalid', 0.0);
    }

    public function testMeasureTextWidthRejectsNonFiniteFontSize(): void
    {
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Font size must be a positive finite number in PDF points.');

        $document->measureTextWidth('Invalid', INF);
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
