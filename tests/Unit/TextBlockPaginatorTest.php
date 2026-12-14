<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayouter;
use Kalle\Pdf\Internal\TextLayout\TextBlockPaginator;
use Kalle\Pdf\TextAlignment;
use PHPUnit\Framework\TestCase;

final class TextBlockPaginatorTest extends TestCase
{
    public function testPaginatorReturnsCompleteFragmentWhenEverythingFits(): void
    {
        $layout = (new TextBlockLayouter(new TextMeasurer()))->layout(
            'Alpha Beta',
            200.0,
            FontReference::helvetica(),
            12.0,
            14.4,
            TextAlignment::Left
        );

        $fragment = (new TextBlockPaginator())->paginate($layout, 100.0);

        self::assertSame(1, $fragment->renderedLineCount());
        self::assertSame(0, $fragment->remainingLineCount());
        self::assertFalse($fragment->hasOverflow());
        self::assertEqualsWithDelta(14.4, $fragment->contentHeight(), 0.0001);
    }

    public function testPaginatorReturnsPartialFragmentWhenHeightIsLimited(): void
    {
        $layout = (new TextBlockLayouter(new TextMeasurer()))->layout(
            'Alpha Beta Gamma',
            45.0,
            FontReference::helvetica(),
            12.0,
            14.4,
            TextAlignment::Left
        );

        $fragment = (new TextBlockPaginator())->paginate($layout, 28.8);

        self::assertSame(['Alpha', 'Beta'], array_map(
            static fn ($line): string => $line->text(),
            $fragment->renderedLines()
        ));
        self::assertSame(['Gamma'], array_map(
            static fn ($line): string => $line->text(),
            $fragment->remainingLines()
        ));
        self::assertTrue($fragment->hasOverflow());
    }

    public function testPaginatorReturnsNoLinesWhenNothingFits(): void
    {
        $layout = (new TextBlockLayouter(new TextMeasurer()))->layout(
            'Alpha Beta',
            45.0,
            FontReference::helvetica(),
            12.0,
            14.4,
            TextAlignment::Left
        );

        $fragment = (new TextBlockPaginator())->paginate($layout, 10.0);

        self::assertSame(0, $fragment->renderedLineCount());
        self::assertSame(2, $fragment->remainingLineCount());
        self::assertTrue($fragment->hasOverflow());
    }
}
