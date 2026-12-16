<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayout;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayouter;
use Kalle\Pdf\Tests\Support\TestFont as Font;
use Kalle\Pdf\TextAlignment;
use PHPUnit\Framework\TestCase;

final class TextBlockLayouterTest extends TestCase
{
    protected function tearDown(): void
    {
        Font::removeWrittenFiles();
    }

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

    public function testCharacterSpacingTakesPartInWrappingAndLineWidth(): void
    {
        $layouter = new TextBlockLayouter(new TextMeasurer());

        // 'Hi' is 11.328 wide and grows to 11.528 with 0.2 between its two characters.
        $plain = $layouter->layout('Hi', 11.4, FontReference::helvetica(), 12.0, 14.4, TextAlignment::Left);
        $spaced = $layouter->layout('Hi', 11.4, FontReference::helvetica(), 12.0, 14.4, TextAlignment::Left, 0.2);
        $fitted = $layouter->layout('Hi', 50.0, FontReference::helvetica(), 12.0, 14.4, TextAlignment::Left, 0.2);

        self::assertSame(['Hi'], self::lineTexts($plain));
        self::assertSame(['H', 'i'], self::lineTexts($spaced));
        self::assertEqualsWithDelta(11.528, $fitted->lines()[0]->width(), 0.0001);
    }

    public function testCharacterSpacingAroundSpacesIsMeasuredOnTheJoinedLine(): void
    {
        $layouter = new TextBlockLayouter(new TextMeasurer());

        // 'Hi Ho' is 30 wide and grows to 30.8 with 0.2 between its five characters.
        $plain = $layouter->layout('Hi Ho', 30.5, FontReference::helvetica(), 12.0, 14.4, TextAlignment::Left);
        $spaced = $layouter->layout('Hi Ho', 30.5, FontReference::helvetica(), 12.0, 14.4, TextAlignment::Left, 0.2);

        self::assertSame(['Hi Ho'], self::lineTexts($plain));
        self::assertSame(['Hi', 'Ho'], self::lineTexts($spaced));
        self::assertEqualsWithDelta(11.528, $spaced->lines()[0]->width(), 0.0001);
        self::assertEqualsWithDelta(15.536, $spaced->lines()[1]->width(), 0.0001);
    }

    public function testALineIsAsWideAsItIsShapedWithItsWords(): void
    {
        // The font kerns A against the space behind it: shaped in one piece, "A B" is 13.5 wide at 10 points,
        // while its words and the space add up to 14.5.
        $kerning = Font::kerning([[Font::A, Font::SPACE, -100]]);
        [$layouter, $font] = self::layouterForFont(['GPOS' => Font::positioning(['kern' => ['pair' => $kerning]])]);

        $layout = $layouter->layout('A B', 14.0, $font, 10.0, 12.0, TextAlignment::Right);

        // The line fits by its shaped width and is placed by it.
        self::assertSame(['A B'], self::lineTexts($layout));
        self::assertEqualsWithDelta(13.5, $layout->lines()[0]->width(), 0.0001);
        self::assertEqualsWithDelta(0.5, $layout->lines()[0]->xOffset(), 0.0001);

        // The kerning that narrows the line is left out when the space is not part of the line.
        self::assertSame(['A', 'B'], self::lineTexts($layouter->layout('A B', 13.0, $font, 10.0, 12.0, TextAlignment::Left)));
    }

    public function testAKerningThatWidensALineKeepsAWordFromIt(): void
    {
        // The font kerns the space against the B behind it: "A B" is 16.5 wide, although its words and the
        // space add up to 14.5.
        $kerning = Font::kerning([[Font::SPACE, Font::B, 200]]);
        [$layouter, $font] = self::layouterForFont(['GPOS' => Font::positioning(['kern' => ['pair' => $kerning]])]);

        $layout = $layouter->layout('A B', 15.0, $font, 10.0, 12.0, TextAlignment::Left);

        self::assertSame(['A', 'B'], self::lineTexts($layout));
    }

    public function testThePiecesOfAWordTooWideForTheLineAreAsWideAsTheyAreShaped(): void
    {
        // The font kerns A against V: shaped, "AV" is 11.5 wide at 10 points, while its characters add up to 12.5.
        $kerning = Font::kerning([[Font::A, Font::V, -100]]);
        [$layouter, $font] = self::layouterForFont(['GPOS' => Font::positioning(['kern' => ['pair' => $kerning]])]);

        $layout = $layouter->layout('AVAVAV', 12.0, $font, 10.0, 12.0, TextAlignment::Left);

        self::assertSame(['AV', 'AV', 'AV'], self::lineTexts($layout));
        self::assertEqualsWithDelta(11.5, $layout->lines()[0]->width(), 0.0001);
    }

    /**
     * A layouter over a font of the test glyphs with the given tables.
     *
     * @param array<string, string> $tables by tag
     *
     * @return array{0: TextBlockLayouter, 1: FontReference}
     */
    private static function layouterForFont(array $tables): array
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(Font::write($tables));

        return [new TextBlockLayouter(new TextMeasurer($store->snapshot())), FontReference::embedded($reference)];
    }

    /**
     * @return list<string>
     */
    private static function lineTexts(TextBlockLayout $layout): array
    {
        return array_map(
            static fn ($line): string => $line->text(),
            $layout->lines()
        );
    }
}
