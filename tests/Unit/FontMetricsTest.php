<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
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
