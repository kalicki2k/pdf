<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\LineMetrics;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
use PHPUnit\Framework\TestCase;

final class FontMetricsTest extends TestCase
{
    private const array VERTICAL = [
        'ascent' => 1638,
        'descent' => -410,
        'lineGap' => 100,
        'capHeight' => 1462,
        'xHeight' => 1056,
        'strikeoutPosition' => 512,
        'strikeoutThickness' => 60,
        'underlinePosition' => -180,
        'underlineThickness' => 40,
    ];

    /**
     * A font of 1000 units per em whose three sets of line metrics differ: the typographic ones in its `OS/2`
     * table, those of its `hhea` table and its Windows ones.
     */
    private const array LINES = [
        'ascent' => 750,
        'descent' => -250,
        'lineGap' => 200,
        'capHeight' => 700,
        'xHeight' => 500,
        'strikeoutPosition' => 250,
        'strikeoutThickness' => 40,
        'underlinePosition' => -100,
        'underlineThickness' => 40,
        'hhea' => ['ascent' => 900, 'descent' => -200, 'lineGap' => 0],
        'win' => ['ascent' => 950, 'descent' => 250],
    ];

    protected function tearDown(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }

    public function testBuiltInHelveticaMetricsAreExposedPerEm(): void
    {
        $metrics = (new Document())->fontMetrics();

        self::assertEqualsWithDelta(0.718, $metrics->ascent(), 0.0001);
        self::assertEqualsWithDelta(-0.207, $metrics->descent(), 0.0001);
        self::assertSame(0.0, $metrics->lineGap());
        self::assertEqualsWithDelta(0.718, $metrics->capHeight(), 0.0001);
        self::assertEqualsWithDelta(0.523, $metrics->xHeight(), 0.0001);
        self::assertEqualsWithDelta(-0.1, $metrics->underlinePosition(), 0.0001);
        self::assertEqualsWithDelta(0.05, $metrics->underlineThickness(), 0.0001);
        self::assertEqualsWithDelta(0.262, $metrics->strikeoutPosition(), 0.0001);
        self::assertEqualsWithDelta(0.05, $metrics->strikeoutThickness(), 0.0001);

        // The built-in font has no tables.
        self::assertNull($metrics->hheaLineMetrics());
        self::assertNull($metrics->typoLineMetrics());
        self::assertNull($metrics->winLineMetrics());
    }

    public function testTheThreeSetsOfLineMetricsOfAFontAreExposedPerEm(): void
    {
        $document = new Document();
        $font = $document->registerFont(TrueTypeFixture::write('lines', [0x41 => 1], [500], 1000, [4], self::LINES));

        $metrics = $document->fontMetrics($font);

        // The font does not ask for its typographic set, so the one of its `hhea` table counts.
        self::assertSame([0.9, -0.2, 0.0], self::line($metrics->hheaLineMetrics()));
        self::assertSame([0.75, -0.25, 0.2], self::line($metrics->typoLineMetrics()));
        self::assertSame([0.95, -0.25, 0.0], self::line($metrics->winLineMetrics()));
        self::assertSame([0.9, -0.2, 0.0], [$metrics->ascent(), $metrics->descent(), $metrics->lineGap()]);
    }

    public function testTheLineMetricsOfARealFontComeFromItsTables(): void
    {
        // Noto Sans 2.004: its three sets agree, and it does not ask for the typographic one.
        $document = new Document();
        $metrics = $document->fontMetrics($document->registerFont(__DIR__ . '/../Fixtures/fonts/NotoSans-Subset.ttf'));

        self::assertSame([1.069, -0.293, 0.0], self::line($metrics->hheaLineMetrics()));
        self::assertSame([1.069, -0.293, 0.0], self::line($metrics->typoLineMetrics()));
        self::assertSame([1.069, -0.293, 0.0], self::line($metrics->winLineMetrics()));
        self::assertSame([1.069, -0.293, 0.0], [$metrics->ascent(), $metrics->descent(), $metrics->lineGap()]);
    }

    /**
     * @return list<float> ascent, descent and line gap
     */
    private static function line(?LineMetrics $metrics): array
    {
        self::assertNotNull($metrics, 'The font carries no such set of line metrics.');

        return [$metrics->ascent(), $metrics->descent(), $metrics->lineGap()];
    }

    public function testEmbeddedFontMetricsComeFromTheFontTables(): void
    {
        $document = new Document();
        $font = $document->registerFont(TrueTypeFixture::write('metrics', [0x41 => 1], [500, 600], 2048, [4], self::VERTICAL));

        $metrics = $document->fontMetrics($font);

        self::assertEqualsWithDelta(0.8, $metrics->ascent(), 0.0001);
        self::assertEqualsWithDelta(-0.2, $metrics->descent(), 0.0001);
        self::assertEqualsWithDelta(0.049, $metrics->lineGap(), 0.0001);
        self::assertEqualsWithDelta(0.714, $metrics->capHeight(), 0.0001);
        self::assertEqualsWithDelta(0.516, $metrics->xHeight(), 0.0001);
        self::assertEqualsWithDelta(-0.088, $metrics->underlinePosition(), 0.0001);
        self::assertEqualsWithDelta(0.02, $metrics->underlineThickness(), 0.0001);
        self::assertEqualsWithDelta(0.25, $metrics->strikeoutPosition(), 0.0001);
        self::assertEqualsWithDelta(0.029, $metrics->strikeoutThickness(), 0.0001);
    }

    public function testFontWithoutXHeightReportsNull(): void
    {
        $document = new Document();
        $font = $document->registerFont(TrueTypeFixture::write('bare', [0x41 => 1], [500, 600]));

        self::assertNull($document->fontMetrics($font)->xHeight());
    }

    public function testFontFromAnotherDocumentIsRejected(): void
    {
        $font = (new Document())->registerFont(__DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('registered on a different document');

        (new Document())->fontMetrics($font);
    }
}
