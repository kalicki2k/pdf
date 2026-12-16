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

    public function testMeasureTextPositionsNameThePlaceBehindEveryCharacter(): void
    {
        $document = new Document();
        $text = 'Sehr geehrte ä Damen';

        $positions = $document->measureTextPositions($text, 12.0);

        // The ä takes two bytes, so the place behind it is the only offset between thirteen and fifteen.
        self::assertSame([0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 15, 16, 17, 18, 19, 20, 21], $positions->offsets());
        self::assertSame(0.0, $positions->widthAt(0));
        self::assertSame($document->measureTextWidth($text, 12.0), $positions->widthAt(21));
    }

    public function testMeasureTextPositionsGiveAnEmptyTextItsStartOnly(): void
    {
        $positions = (new Document())->measureTextPositions('', 12.0);

        self::assertSame([0], $positions->offsets());
        self::assertSame(0.0, $positions->widthAt(0));
        self::assertSame(0.0, $positions->widthBetween(0, 0));
    }

    public function testMeasureTextPositionsGiveEveryPieceTheWidthItHasAloneWithoutKerning(): void
    {
        $document = new Document();
        $options = TextOptions::withFont($document->registerFont($this->ttfFixturePath()));
        $text = 'Zwischen den';

        $positions = $document->measureTextPositions($text, 12.0, $options);

        self::assertSame($document->measureTextWidth($text, 12.0, $options), $positions->widthAt(12));
        self::assertSame(0.0, $positions->widthBetween(4, 4));

        foreach ($positions->offsets() as $index => $from) {
            foreach (array_slice($positions->offsets(), $index) as $to) {
                self::assertSame(
                    $document->measureTextWidth(substr($text, $from, $to - $from), 12.0, $options),
                    $positions->widthBetween($from, $to)
                );
            }
        }
    }

    public function testMeasureTextPositionsKeepTheKerningAtTheEndsOfAPiece(): void
    {
        $document = new Document();
        $options = TextOptions::withFont($document->registerFont(__DIR__ . '/../Fixtures/fonts/NotoSans-Subset.ttf'));

        $positions = $document->measureTextPositions('To VA', 1000.0, $options);

        // The font kerns T against o, so the text up to the T is narrower than the T on its own, and V against A.
        self::assertEqualsWithDelta(486.0, $positions->widthAt(1), 0.0001);
        self::assertEqualsWithDelta(556.0, $document->measureTextWidth('T', 1000.0, $options), 0.0001);
        self::assertEqualsWithDelta($document->measureTextWidth('To VA', 1000.0, $options), $positions->widthAt(5), 0.0001);

        // The width of a piece is the difference of the widths of the text up to its ends.
        self::assertEqualsWithDelta($positions->widthAt(4) - $positions->widthAt(1), $positions->widthBetween(1, 4), 0.0001);
    }

    public function testMeasureTextPositionsCountCharacterSpacingBetweenTheCharactersOfAPieceOnly(): void
    {
        $document = new Document();
        $text = 'Sehr geehrte';
        $options = TextOptions::withCharacterSpacing(0.5);

        $positions = $document->measureTextPositions($text, 12.0, $options);
        $without = $document->measureTextPositions($text, 12.0);

        // 'Sehr' is 25.344 wide and grows by the spacing between its four characters.
        self::assertEqualsWithDelta(26.844, $positions->widthBetween(0, 4), 0.0001);
        self::assertSame($document->measureTextWidth($text, 12.0, $options), $positions->widthAt(12));

        // A piece of one character gets no spacing, and one between two offsets loses the one at its start.
        self::assertSame($without->widthBetween(0, 1), $positions->widthBetween(0, 1));
        self::assertSame($without->widthBetween(0, 4), $positions->widthBetween(0, 4, 0.0));
    }

    public function testMeasureTextPositionsMeasureAFallbackCharacterWithItsFont(): void
    {
        $document = new Document();
        $document->registerFallbackFont($this->ttfFixturePath());
        $fallback = TextOptions::withFont($document->registerFont($this->ttfFixturePath()));
        $text = 'Łódź';

        $positions = $document->measureTextPositions($text, 12.0);

        // The built-in font has ó and d; Ł and ź come from the fallback font, a glyph of which is 600.09765625 of its 2048 units wide.
        self::assertEqualsWithDelta(7.2012, $positions->widthAt(2), 0.0001);
        self::assertSame($document->measureTextWidth('Ł', 12.0, $fallback), $positions->widthAt(2));
        self::assertSame($document->measureTextWidth($text, 12.0), $positions->widthAt(7));
    }

    public function testMeasureTextPositionsRejectOffsetsThatAreNotBehindACharacter(): void
    {
        $positions = (new Document())->measureTextPositions('ä', 12.0);

        foreach ([-1, 1, 3, 4] as $offset) {
            try {
                $positions->widthAt($offset);
                self::fail('Offset ' . $offset . ' is not the place behind a character.');
            } catch (ValidationException $error) {
                self::assertSame('The offsets must be two of the named offsets of the text, the first not behind the second.', $error->getMessage());
            }
        }
    }

    public function testMeasureTextPositionsRejectAFirstOffsetBehindTheSecond(): void
    {
        $positions = (new Document())->measureTextPositions('ab', 12.0);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The offsets must be two of the named offsets of the text, the first not behind the second.');

        $positions->widthBetween(2, 0);
    }

    public function testMeasureTextPositionsRejectUnsupportedCharactersClearly(): void
    {
        $document = new Document();

        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage('U+6F22');

        $document->measureTextPositions('Unsupported 漢', 12.0);
    }

    public function testMeasureTextPositionsRejectFontsFromDifferentDocuments(): void
    {
        $foreignFont = (new Document())->registerFont($this->ttfFixturePath());
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided font was registered on a different document.');

        $document->measureTextPositions('Cross document font', 12.0, TextOptions::withFont($foreignFont));
    }

    public function testMeasureTextPositionsRejectsInvalidFontSize(): void
    {
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Font size must be a positive finite number in PDF points.');

        $document->measureTextPositions('Invalid', -1.0);
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
