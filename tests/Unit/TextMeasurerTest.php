<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\Text\TextRun;
use PHPUnit\Framework\TestCase;

final class TextMeasurerTest extends TestCase
{
    public function testMeasureUsesEmbeddedFontAdvanceWidthsFromFontAsset(): void
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(__DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf');
        $measurer = new TextMeasurer($store->snapshot());

        $width = $measurer->measure(new TextRun('Mono', FontReference::embedded($reference)), 12.0);

        self::assertEqualsWithDelta(28.8, $width, 0.0001);
    }

    public function testMeasureReturnsZeroForEmptyStrings(): void
    {
        $measurer = new TextMeasurer();

        self::assertSame(0.0, $measurer->measure(new TextRun('', FontReference::helvetica()), 12.0));
    }

    public function testMeasureSplitsWidthsAcrossSelectedAndFallbackFont(): void
    {
        $store = new FontAssetStore();
        $store->addFallbackFont($store->resolvePath(__DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf'));
        $measurer = new TextMeasurer($store->snapshot());

        // Helvetica 'A' is 667 wide, Noto Mono 'Ł' is 600 wide.
        $width = $measurer->measure(new TextRun('AŁ', FontReference::helvetica()), 12.0);

        self::assertEqualsWithDelta(15.204, $width, 0.0001);
    }

    public function testCharacterSpacingIsAddedBetweenCharactersOnly(): void
    {
        $measurer = new TextMeasurer();
        $textRun = new TextRun('Hi', FontReference::helvetica());

        self::assertEqualsWithDelta(11.328, $measurer->measure($textRun, 12.0), 0.0001);
        self::assertEqualsWithDelta(11.528, $measurer->measure($textRun, 12.0, 0.2), 0.0001);
        self::assertEqualsWithDelta(11.328, $measurer->measure($textRun, 12.0, 0.0), 0.0001);
        self::assertEqualsWithDelta(8.664, $measurer->measure(new TextRun('H', FontReference::helvetica()), 12.0, 5.0), 0.0001);
    }

    public function testCharacterSpacingIsAlsoAddedBetweenFallbackSegments(): void
    {
        $store = new FontAssetStore();
        $store->addFallbackFont($store->resolvePath(__DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf'));
        $measurer = new TextMeasurer($store->snapshot());

        $width = $measurer->measure(new TextRun('AŁ', FontReference::helvetica()), 12.0, 0.2);

        self::assertEqualsWithDelta(15.404, $width, 0.0001);
    }

    public function testNegativeCharacterSpacingNarrowsTheText(): void
    {
        $measurer = new TextMeasurer();

        $width = $measurer->measure(new TextRun('Hi', FontReference::helvetica()), 12.0, -1.0);

        self::assertEqualsWithDelta(10.328, $width, 0.0001);
    }
}
