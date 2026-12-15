<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Font\FontUnits;
use Kalle\Pdf\Internal\Font\ShapingEnvironment;
use Kalle\Pdf\Internal\Text\FontShaper;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

/**
 * A real font with real layout tables, reduced to the glyphs these tests need. The glyphs, advances and kerning
 * are the ones that HarfBuzz 15.0.0 shapes with the original font, in thousandths of the font size.
 */
final class NotoSansShapingTest extends TestCase
{
    private const string FONT = __DIR__ . '/../Fixtures/fonts/NotoSans-Subset.ttf';

    public function testPairsOfTheFontAreKerned(): void
    {
        self::assertSame([[34, 639, -40, [0x41]], [55, 600, 0, [0x56]]], self::shape('AV'));
        self::assertSame([[53, 556, -70, [0x54]], [80, 605, 0, [0x6F]]], self::shape('To'));
        self::assertSame([[53, 556, -70, [0x54]], [80, 605, -20, [0x6F]], [90, 510, 0, [0x79]], [80, 605, 0, [0x6F]]], self::shape('Toyo'));

        // A pair that the font does not kern follows its advances.
        self::assertSame([[45, 524, 0, [0x4C]], [90, 510, 0, [0x79]]], self::shape('Ly'));
    }

    public function testLigaturesOfTheFontTakeThePlaceOfTheirCharacters(): void
    {
        self::assertSame([[356, 602, 0, [0x66, 0x69]]], self::shape('fi'));
        self::assertSame([[80, 605, 0, [0x6F]], [358, 946, 0, [0x66, 0x66, 0x69]], [68, 480, 0, [0x63]], [70, 564, 0, [0x65]]], self::shape('office'));

        // The ligature typed as one character shows the same glyph for that character alone.
        self::assertSame([[356, 602, 0, [0xFB01]]], self::shape("\u{FB01}"));
    }

    public function testADecomposedCharacterShowsTheGlyphOfTheComposedOne(): void
    {
        self::assertSame([[169, 564, 0, [0x65, 0x301]]], self::shape("e\u{0301}"));
    }

    public function testASoftHyphenShowsNoGlyphAndKeepsTheKerning(): void
    {
        self::assertSame([[34, 639, -40, [0x41]], [55, 600, 0, [0x56]]], self::shape("A\u{00AD}V"));
    }

    public function testOutputOfADocumentCarriesTheKerningAndTheLigature(): void
    {
        $document = new Document();
        $font = $document->registerFont(self::FONT);
        $document->addPage()->drawText('office AV', 50, 780, 12.0, TextOptions::withFont($font));

        $output = $document->output();

        // The subset numbers its glyphs by the characters of the text: the space, A, V, c, e, the ligature ffi
        // for f and i, and o.
        self::assertStringContainsString("BT\n/F1 12 Tf\n50 780 Td\n[<000700060004000500010002> 40 <0003>] TJ\nET\n", $output);
        self::assertStringContainsString('/W [ 1 [260] 2 [639] 3 [600] 4 [480] 5 [564] 6 [946] 7 [605] ]', $output);
        self::assertStringContainsString("<0006> <006600660069>\n", $output);
        self::assertStringContainsString("<0002> <0041>\n", $output);
    }

    /**
     * @return list<array{0: int, 1: int, 2: int, 3: list<int>}> glyph, advance, kerning and code points
     */
    private static function shape(string $text): array
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(self::FONT);
        $asset = $store->snapshot()->fontFor($reference);
        $environment = ShapingEnvironment::load($asset);
        self::assertNotNull($environment, 'The font has no layout tables.');
        $unitsPerEm = $environment->unitsPerEm;
        $codePoints = array_map(static fn (string $character): int => mb_ord($character, 'UTF-8'), mb_str_split($text, 1, 'UTF-8') ?: []);
        $shaped = [];

        foreach (FontShaper::shape($asset, $codePoints) as $glyph) {
            $shaped[] = [$glyph->glyphId, FontUnits::toThousandths($asset->widthForGlyphId($glyph->glyphId), $unitsPerEm), $glyph->kerning, $glyph->codePoints];
        }

        return $shaped;
    }
}
