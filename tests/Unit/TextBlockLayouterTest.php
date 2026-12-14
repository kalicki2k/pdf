<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayouter;
use Kalle\Pdf\TextAlignment;
use PHPUnit\Framework\TestCase;

final class TextBlockLayouterTest extends TestCase
{
    public function testLayouterWrapsAcrossMultipleLinesWithinWidth(): void
    {
        $layouter = new TextBlockLayouter(new TextMeasurer());

        $layout = $layouter->layout('Alpha Beta Gamma', 45.0, FontReference::helvetica(), 12.0, 14.4, TextAlignment::Left);

        self::assertSame(['Alpha', 'Beta', 'Gamma'], array_map(
            static fn ($line): string => $line->text(),
            $layout->lines()
        ));
        self::assertSame(3, $layout->lineCount());
        self::assertEqualsWithDelta(43.2, $layout->height(), 0.0001);
    }

    public function testLayouterPreservesExplicitNewlineBreaks(): void
    {
        $layouter = new TextBlockLayouter(new TextMeasurer());

        $layout = $layouter->layout("One\n\nTwo", 200.0, FontReference::helvetica(), 12.0, 14.4, TextAlignment::Left);

        self::assertSame(['One', '', 'Two'], array_map(
            static fn ($line): string => $line->text(),
            $layout->lines()
        ));
    }

    public function testLayouterAppliesCenterAndRightAlignmentOffsets(): void
    {
        $layouter = new TextBlockLayouter(new TextMeasurer());

        $centerLayout = $layouter->layout('Hi', 40.0, FontReference::helvetica(), 12.0, 14.4, TextAlignment::Center);
        $rightLayout = $layouter->layout('Hi', 40.0, FontReference::helvetica(), 12.0, 14.4, TextAlignment::Right);

        self::assertEqualsWithDelta(14.336, $centerLayout->lines()[0]->xOffset(), 0.0001);
        self::assertEqualsWithDelta(28.672, $rightLayout->lines()[0]->xOffset(), 0.0001);
    }

    public function testLayouterSplitsOverlongTokensDeterministicallyAtCharacterBoundaries(): void
    {
        $layouter = new TextBlockLayouter(new TextMeasurer());

        $layout = $layouter->layout('Supercalifragilistic', 20.0, FontReference::helvetica(), 12.0, 14.4, TextAlignment::Left);

        self::assertSame(
            ['Su', 'per', 'cali', 'fra', 'gili', 'stic'],
            array_map(static fn ($line): string => $line->text(), $layout->lines())
        );
    }
}
