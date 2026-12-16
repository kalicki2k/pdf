<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Font\OpenTypeReader;
use Kalle\Pdf\Internal\Font\ShapingEnvironment;
use Kalle\Pdf\Internal\Font\TrueTypeFontAsset;
use Kalle\Pdf\Internal\Font\TrueTypeFontReader;
use Kalle\Pdf\Internal\Font\TrueTypeGlyph;
use Kalle\Pdf\Internal\Font\VariationAxisValues;
use Kalle\Pdf\Internal\Text\FontShaper;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

/**
 * A real variable font with real layout tables, reduced to the glyphs these tests need. The glyphs, advances
 * and kerning at each location are the ones that HarfBuzz 15.0.0 shapes with it, in thousandths of the font
 * size.
 */
final class NotoSansVariableShapingTest extends TestCase
{
    private const string FONT = __DIR__ . '/../Fixtures/fonts/NotoSans-Variable-Subset.ttf';

    public function testTheWeightAxisMovesTheAdvancesAndKeepsTheKerning(): void
    {
        self::assertSame([[34, 639.0, -40.0, [0x41]], [55, 600.0, 0.0, [0x56]]], self::shape('AV'));
        self::assertSame([[34, 692.0, -40.0, [0x41]], [55, 650.0, 0.0, [0x56]]], self::shape('AV', ['wght' => 700.0]));
        self::assertSame([[34, 599.0, -40.0, [0x41]], [55, 576.0, 0.0, [0x56]]], self::shape('AV', ['wght' => 250.0]));
        self::assertSame([[34, 726.0, -40.0, [0x41]], [55, 694.0, 0.0, [0x56]]], self::shape('AV', ['wght' => 900.0]));

        // A value beyond the range of its axis stands at the end of the axis.
        self::assertSame([[34, 726.0, -40.0, [0x41]], [55, 694.0, 0.0, [0x56]]], self::shape('AV', ['wght' => 5000.0]));
        self::assertSame([[34, 577.0, -40.0, [0x41]], [55, 563.0, 0.0, [0x56]]], self::shape('AV', ['wght' => -50.0]));

        // A value between the named instances takes the way through the mapping of the axis.
        self::assertSame([[34, 618.0, -40.0, [0x41]], [55, 588.0, 0.0, [0x56]]], self::shape('AV', ['wght' => 333.3]));

        // The default named is the default instance.
        self::assertSame([[34, 639.0, -40.0, [0x41]], [55, 600.0, 0.0, [0x56]]], self::shape('AV', ['wght' => 400.0]));
    }

    public function testLigaturesTakeThePlaceOfTheirCharactersAtEveryWeight(): void
    {
        self::assertSame([[228, 602.0, 0.0, [0x66, 0x69]]], self::shape('fi'));
        self::assertSame([[228, 685.0, 0.0, [0x66, 0x69]]], self::shape('fi', ['wght' => 700.0]));
        self::assertSame([[228, 524.0, 0.0, [0x66, 0x69]]], self::shape('fi', ['wght' => 250.0]));

        self::assertSame([
            [80, 625.0, 0.0, [0x6F]], [230, 1071.0, 0.0, [0x66, 0x66, 0x69]], [68, 516.0, 0.0, [0x63]], [70, 597.0, 0.0, [0x65]],
            [1, 260.0, 0.0, [0x20]], [34, 692.0, -40.0, [0x41]], [55, 650.0, 0.0, [0x56]],
        ], self::shape('office AV', ['wght' => 700.0]));
    }

    public function testADocumentMeasuresAndDrawsATextAtALocation(): void
    {
        $document = new Document();
        $regular = $document->registerFont(self::FONT);
        $bold = $document->registerFont(self::FONT, null, ['wght' => 700.0]);

        self::assertSame(
            ['wght' => ['minimum' => 100.0, 'default' => 400.0, 'maximum' => 900.0, 'hidden' => false]],
            $document->fontVariationAxes($regular)
        );

        self::assertSame(40.54, $document->measureTextWidth('office AV', 10.0, TextOptions::withFont($regular)));
        self::assertSame(43.71, $document->measureTextWidth('office AV', 10.0, TextOptions::withFont($bold)));
        self::assertSame(107.73, $document->measureTextWidth('Hamburgefonstiv 0123', 10.0, TextOptions::withFont($regular)));
        self::assertSame(113.03, $document->measureTextWidth('Hamburgefonstiv 0123', 10.0, TextOptions::withFont($bold)));

        // Both fonts go into the document, each with the widths of its location.
        self::assertCount(2, $document->fontAssetStore()->fonts());
        $document->addPage()->drawText('AV', 50, 780, 12.0, TextOptions::withFont($regular));
        $document->addPage()->drawText('AV', 50, 760, 12.0, TextOptions::withFont($bold));
        $output = $document->output();

        self::assertSame(1, substr_count($output, "/W [ 1 [639] 2 [600] ]"));
        self::assertSame(1, substr_count($output, "/W [ 1 [692] 2 [650] ]"));
        self::assertMatchesRegularExpression('/\/BaseFont \/[A-Z]{6}\+NotoSans-Regular\s/', $output);
        self::assertMatchesRegularExpression('/\/BaseFont \/[A-Z]{6}\+NotoSans-Regular_wght700\s/', $output);
    }

    public function testTheEmbeddedFontOfALocationCarriesTheOutlinesAndTheMetricsOfTheLocation(): void
    {
        $document = new Document();
        $bold = $document->registerFont(self::FONT, null, ['wght' => 700.0]);
        $document->addPage()->drawText('AVo', 50, 780, 12.0, TextOptions::withFont($bold));
        $output = $document->output();

        // The missing glyph, A, V and o as FreeType 2.15 gives them at the location, in font units.
        self::assertSame([589.0, 692.0, 650.0, 625.0], self::embeddedAdvances($output));
        self::assertSame([
            [[527, 0], [472, 168], [220, 168], [165, 0], [0, 0], [251, 717], [439, 717], [692, 0], [387, 451], [383, 466], [366, 526], [350, 589], [345, 609], [341, 586], [326, 526], [312, 470], [307, 451], [256, 296], [437, 296]],
            [[650, 714], [407, 0], [242, 0], [0, 714], [153, 714], [287, 289], [291, 278], [306, 219], [322, 154], [325, 132], [328, 154], [343, 219], [359, 278], [362, 289], [497, 714]],
            [[577, 274], [577, 206], [540, 100], [471, 28], [373, -10], [311, -10], [253, -10], [157, 28], [87, 100], [47, 206], [47, 274], [47, 365], [111, 491], [231, 556], [314, 556], [391, 556], [509, 491], [577, 365], [201, 274], [201, 221], [224, 145], [273, 105], [313, 105], [352, 105], [401, 145], [423, 221], [423, 274], [423, 328], [400, 402], [352, 441], [312, 441], [254, 441], [201, 355]],
        ], self::embeddedOutlines($output));
    }

    /**
     * The font program the document embeds for the only font it draws with, read as a font of its own.
     */
    private static function embeddedFont(string $output): TrueTypeFontAsset
    {
        self::assertSame(1, preg_match('/\/Length (\d+) \/Length1 \1 >>\nstream\n(.*?)\nendstream/s', $output, $match), 'The document embeds one font program.');
        $program = $match[2] ?? null;
        self::assertIsString($program);

        return TrueTypeFontReader::fromData('embedded.ttf', $program);
    }

    /**
     * @return list<float> the advance of each glyph of the embedded font in thousandths of the em
     */
    private static function embeddedAdvances(string $output): array
    {
        $font = self::embeddedFont($output);

        return array_map(static fn (int $glyphId): float => $font->widthForGlyphId($glyphId), array_keys($font->widthsByGlyphId));
    }

    /**
     * @return list<list<array{0:int, 1:int}>> the points of each glyph of the embedded font behind the missing one, in font units
     */
    private static function embeddedOutlines(string $output): array
    {
        $font = self::embeddedFont($output);
        $outlines = [];

        foreach (array_slice(array_keys($font->widthsByGlyphId), 1) as $glyphId) {
            $outlines[] = TrueTypeGlyph::parse($font->instance?->glyphData($glyphId) ?? self::rawGlyphData($font, $glyphId))->points;
        }

        return $outlines;
    }

    private static function rawGlyphData(TrueTypeFontAsset $font, int $glyphId): string
    {
        $reader = OpenTypeReader::forFont($font->data);
        $loca = $reader->table('loca');
        $glyf = $reader->table('glyf');
        self::assertNotNull($loca);
        self::assertNotNull($glyf);

        return $reader->bytes(
            $glyf['offset'] + $reader->uint32($loca['offset'] + 4 * $glyphId),
            $reader->uint32($loca['offset'] + 4 * ($glyphId + 1)) - $reader->uint32($loca['offset'] + 4 * $glyphId)
        );
    }

    /**
     * @param array<string, float> $axisValues the value on each axis of the font
     *
     * @return list<array{0: int, 1: float, 2: float, 3: list<int>}> glyph, advance, kerning and code points
     */
    private static function shape(string $text, array $axisValues = []): array
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(self::FONT, null, $axisValues === [] ? null : VariationAxisValues::of($axisValues));
        $asset = $store->snapshot()->fontFor($reference);
        self::assertNotNull(ShapingEnvironment::load($asset), 'The font has no layout tables.');
        $codePoints = array_map(static fn (string $character): int => mb_ord($character, 'UTF-8'), mb_str_split($text, 1, 'UTF-8') ?: []);
        $shaped = [];

        foreach (FontShaper::shape($asset, $codePoints) as $glyph) {
            $shaped[] = [$glyph->glyphId, $asset->widthForGlyphId($glyph->glyphId), $glyph->kerning, $glyph->codePoints];
        }

        return $shaped;
    }
}
