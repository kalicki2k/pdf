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
}
