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

final class VariableFontRegistrationTest extends TestCase
{
    private const string VARIABLE = __DIR__ . '/../Fixtures/fonts/NotoSans-Variable-Subset.ttf';
    private const string STATIC = __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';

    public function testALocationOfAFileIsAFontOfItsOwn(): void
    {
        $document = new Document();

        $regular = $document->registerFont(self::VARIABLE);
        $bold = $document->registerFont(self::VARIABLE, null, ['wght' => 700.0]);
        $boldAgain = $document->registerFont(self::VARIABLE, null, ['wght' => 700.0]);
        $wide = $document->registerFont(self::VARIABLE, [[0x41, 0x5A]], ['wght' => 700.0]);

        self::assertCount(3, $document->fontAssetStore()->fonts());
        self::assertSame(63.9, self::widthOf($document, 'A', $regular));
        self::assertSame(69.2, self::widthOf($document, 'A', $bold));
        self::assertSame(69.2, self::widthOf($document, 'A', $boldAgain));
        self::assertSame(69.2, self::widthOf($document, 'A', $wide));

        // An axis that is not named stands at its default, and an int counts as a value all the same.
        self::assertSame(69.2, self::widthOf($document, 'A', $document->registerFont(self::VARIABLE, null, ['wght' => 700])));
        self::assertSame(63.9, self::widthOf($document, 'A', $document->registerFont(self::VARIABLE, null, ['wght' => 400.0])));
    }

    public function testTheAxesOfAFontTellItsRangeAndWhichOfThemItHides(): void
    {
        $document = new Document();

        self::assertSame(
            ['wght' => ['minimum' => 100.0, 'default' => 400.0, 'maximum' => 900.0, 'hidden' => false]],
            $document->fontVariationAxes($document->registerFont(self::VARIABLE, null, ['wght' => 700.0]))
        );
        self::assertSame([], $document->fontVariationAxes($document->registerFont(self::STATIC)));
    }

    public function testAFallbackFontStandsAtItsLocation(): void
    {
        $document = new Document();

        // The main font shows A to U only; the fallback comes in for V, where it stands at its weight.
        $main = $document->registerFont(self::VARIABLE, [[0x41, 0x55]]);
        $document->registerFallbackFont(self::VARIABLE, null, ['wght' => 700.0]);

        $options = TextOptions::withFont($main);
        self::assertSame(63.9, $document->measureTextWidth('A', 100.0, $options));
        self::assertSame(65.0, $document->measureTextWidth('V', 100.0, $options));
    }

    public function testAFallbackFontIsRegisteredOncePerLocation(): void
    {
        $document = new Document();

        $document->registerFallbackFont(self::VARIABLE, null, ['wght' => 700.0]);
        $document->registerFallbackFont(self::VARIABLE, null, ['wght' => 700.0]);
        $document->registerFallbackFont(self::VARIABLE);

        self::assertCount(2, $document->fontAssetStore()->fallbackFonts());
    }

    public function testAValueIsNamedByTheTagOfItsAxis(): void
    {
        $document = new Document();

        foreach ([
            ['ab' => 700.0],
            ['weight' => 700.0],
            [700.0],
            ['wght' => '700'],
            ['wght' => NAN],
            ['wght' => null],
            [true => 700.0],
        ] as $axisValues) {
            try {
                $document->registerFont(self::VARIABLE, null, $axisValues);
                self::fail(sprintf('The axis values %s are not accepted.', json_encode($axisValues)));
            } catch (ValidationException $exception) {
                self::assertStringContainsString('variation axis', $exception->getMessage());
            }
        }
    }

    public function testAnAxisTheFontDoesNotHaveIsRejected(): void
    {
        $document = new Document();

        $this->expectException(InvalidFontException::class);
        $this->expectExceptionMessage('slnt');

        $document->registerFont(self::VARIABLE, null, ['slnt' => 10.0]);
    }

    public function testValuesOnTheAxesOfAFontThatIsNotVariableAreRejected(): void
    {
        $document = new Document();

        $this->expectException(UnsupportedFontException::class);
        $this->expectExceptionMessage('not a variable font');

        $document->registerFont(self::STATIC, null, ['wght' => 700.0]);
    }

    public function testTheAxesOfAForeignFontAreRejected(): void
    {
        $document = new Document();
        $foreignFont = (new Document())->registerFont(self::VARIABLE);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('registered on a different document');

        $document->fontVariationAxes($foreignFont);
    }

    private static function widthOf(Document $document, string $text, Font $font): float
    {
        return $document->measureTextWidth($text, 100.0, TextOptions::withFont($font));
    }
}
