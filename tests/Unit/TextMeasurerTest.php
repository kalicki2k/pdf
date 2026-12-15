<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\Text\TextRun;
use Kalle\Pdf\Tests\Support\TestFont as Font;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
use PHPUnit\Framework\TestCase;

final class TextMeasurerTest extends TestCase
{
    protected function tearDown(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }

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

    public function testKerningOfAnEmbeddedFontNarrowsTheText(): void
    {
        $kerning = Font::kerning([[Font::A, Font::B, -100]]);
        [$measurer, $font] = self::measurerForFont(['GPOS' => Font::positioning(['kern' => ['pair' => $kerning]])]);

        // A and B are 600 wide; the kerning of the pair takes 100 from A.
        self::assertEqualsWithDelta(13.2, $measurer->measure(new TextRun('AB', $font), 12.0), 0.0001);
        self::assertEqualsWithDelta(14.4, $measurer->measure(new TextRun('AC', $font), 12.0), 0.0001);
    }

    public function testALigatureIsOneCharacterToTheCharacterSpacing(): void
    {
        // The ligature fi is 600 wide, as much as one character of the font; f and l apart come to 630.
        [$measurer, $font] = self::measurerForFont(['GSUB' => Font::substitution(['liga' => ['pair' => Font::ligatures()]])]);

        self::assertEqualsWithDelta(7.2, $measurer->measure(new TextRun('fi', $font), 12.0, 1.0), 0.0001);
        self::assertEqualsWithDelta(8.56, $measurer->measure(new TextRun('fl', $font), 12.0, 1.0), 0.0001);
    }

    public function testACharacterThatShowsNoGlyphTakesNoWidthAndNoCharacterSpacing(): void
    {
        // The soft hyphen between A and B shows no glyph, whether the font has one or not.
        foreach ([Font::GLYPH_IDS, Font::GLYPH_IDS + [0xAD => 15]] as $glyphIds) {
            [$measurer, $font] = self::measurerForFont([], $glyphIds);

            self::assertEqualsWithDelta(15.4, $measurer->measure(new TextRun("A\u{00AD}B", $font), 12.0, 1.0), 0.0001);
            self::assertEqualsWithDelta(7.2, $measurer->measure(new TextRun("A\u{00AD}", $font), 12.0, 1.0), 0.0001);
            self::assertSame(0.0, $measurer->measure(new TextRun("\u{00AD}", $font), 12.0, 1.0));
        }
    }

    /**
     * A measurer over a store that knows a font of the test glyphs.
     *
     * @param array<string, string> $tables by tag
     * @param null|array<int, int> $glyphIds by code point
     *
     * @return array{0: TextMeasurer, 1: FontReference}
     */
    private static function measurerForFont(array $tables = [], ?array $glyphIds = null): array
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(Font::write($tables, $glyphIds));

        return [new TextMeasurer($store->snapshot()), FontReference::embedded($reference)];
    }
}
