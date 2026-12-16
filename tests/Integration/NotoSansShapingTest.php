<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\Internal\Font\FontAssetStore;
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
        self::assertSame([[34, 639.0, -40.0, [0x41]], [55, 600.0, 0.0, [0x56]]], self::shape('AV'));
        self::assertSame([[53, 556.0, -70.0, [0x54]], [80, 605.0, 0.0, [0x6F]]], self::shape('To'));
        self::assertSame([[53, 556.0, -70.0, [0x54]], [80, 605.0, -20.0, [0x6F]], [90, 510.0, 0.0, [0x79]], [80, 605.0, 0.0, [0x6F]]], self::shape('Toyo'));

        // A pair that the font does not kern follows its advances.
        self::assertSame([[45, 524.0, 0.0, [0x4C]], [90, 510.0, 0.0, [0x79]]], self::shape('Ly'));
    }

    public function testLigaturesOfTheFontTakeThePlaceOfTheirCharacters(): void
    {
        self::assertSame([[356, 602.0, 0.0, [0x66, 0x69]]], self::shape('fi'));
        self::assertSame([[80, 605.0, 0.0, [0x6F]], [358, 946.0, 0.0, [0x66, 0x66, 0x69]], [68, 480.0, 0.0, [0x63]], [70, 564.0, 0.0, [0x65]]], self::shape('office'));

        // The ligature typed as one character shows the same glyph for that character alone.
        self::assertSame([[356, 602.0, 0.0, [0xFB01]]], self::shape("\u{FB01}"));
    }

    public function testADecomposedCharacterShowsTheGlyphOfTheComposedOne(): void
    {
        self::assertSame([[169, 564.0, 0.0, [0x65, 0x301]]], self::shape("e\u{0301}"));
    }

    public function testASoftHyphenShowsNoGlyphAndKeepsTheKerning(): void
    {
        self::assertSame([[34, 639.0, -40.0, [0x41]], [55, 600.0, 0.0, [0x56]]], self::shape("A\u{00AD}V"));
    }

    public function testTheLanguageOfTheTextSelectsTheLocalizedFormsOfItsScript(): void
    {
        // The comma below s and t is the Romanian form of the cedilla that the font shows by default.
        self::assertSame([[286, 479.0, 0.0, [0x15F]], [347, 361.0, 0.0, [0x163]]], self::shape("şţ"));
        self::assertSame([[286, 479.0, 0.0, [0x15F]], [347, 361.0, 0.0, [0x163]]], self::shape("şţ", 'tr'));
        self::assertSame([[320, 479.0, 0.0, [0x15F]], [290, 361.0, 0.0, [0x163]]], self::shape("şţ", 'ro'));
        self::assertSame([[320, 479.0, 0.0, [0x15F]], [290, 361.0, 0.0, [0x163]]], self::shape("şţ", 'ro-RO'));
        self::assertSame([[320, 479.0, 0.0, [0x15F]], [290, 361.0, 0.0, [0x163]]], self::shape("şţ", 'mo'));
    }

    public function testACatalanTextShowsTheMiddleDotBetweenTwoLsAsOneGlyph(): void
    {
        self::assertSame([[77, 258.0, 0.0, [0x6C]], [119, 268.0, 0.0, [0xB7]], [77, 258.0, 0.0, [0x6C]]], self::shape('l·l'));
        self::assertSame([[255, 268.0, 0.0, [0x6C, 0xB7]], [77, 258.0, 0.0, [0x6C]]], self::shape('l·l', 'ca'));
        self::assertSame([[254, 524.0, 0.0, [0x4C, 0xB7]], [45, 524.0, 0.0, [0x4C]]], self::shape('L·L', 'ca'));
    }

    public function testTheFeaturesTheTextAsksForSwitchItsFormsOnAndOff(): void
    {
        self::assertSame([[17, 572.0, 0.0, [0x30]]], self::shape('0'));
        self::assertSame([[561, 572.0, 0.0, [0x30]]], self::shape('0', features: ['zero' => true]));
        self::assertSame([[531, 547.0, 0.0, [0x30]], [532, 547.0, 0.0, [0x31]], [533, 547.0, 0.0, [0x32]], [534, 547.0, 0.0, [0x33]]], self::shape('0123', features: ['onum' => true]));
        self::assertSame([[401, 528.0, 0.0, [0x61]]], self::shape('a', features: ['smcp' => true]));

        self::assertSame([[71, 344.0, 0.0, [0x66]], [74, 258.0, 0.0, [0x69]]], self::shape('fi', features: ['liga' => false]));
        self::assertSame([[34, 639.0, 0.0, [0x41]], [55, 600.0, 0.0, [0x56]]], self::shape('AV', features: ['kern' => false]));
    }

    public function testADocumentMeasuresAndDrawsATextWithItsLanguageAndItsFeatures(): void
    {
        $document = new Document();
        $font = $document->registerFont(self::FONT);
        $plain = TextOptions::withFont($font);
        $catalan = $plain->andLanguage('ca');
        $oldStyle = $plain->andOpenTypeFeatures(['onum' => true]);

        self::assertSame(7.84, $document->measureTextWidth('l·l', 10.0, $plain));
        self::assertSame(5.26, $document->measureTextWidth('l·l', 10.0, $catalan));
        self::assertSame(11.44, $document->measureTextWidth('01', 10.0, $plain));
        self::assertSame(10.94, $document->measureTextWidth('01', 10.0, $oldStyle));

        $page = $document->addPage();
        $page->drawText('l·l', 50, 780, 12.0, $plain);
        $page->drawText('l·l', 50, 760, 12.0, $catalan);
        $output = $document->output();

        // The glyph of the first l and the middle dot together maps back to both characters only in the Catalan line.
        self::assertSame(1, substr_count($output, "<006C00B7>\n"));
        self::assertSame(1, substr_count($output, "<006C>\n"));
        self::assertSame(1, substr_count($output, "<00B7>\n"));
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
     * @param string $language the language of the text as a BCP 47 tag
     * @param array<string, bool> $features the OpenType features the text asks for by tag
     *
     * @return list<array{0: int, 1: float, 2: float, 3: list<int>}> glyph, advance, kerning and code points
     */
    private static function shape(string $text, string $language = '', array $features = []): array
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(self::FONT);
        $asset = $store->snapshot()->fontFor($reference);
        $environment = ShapingEnvironment::load($asset);
        self::assertNotNull($environment, 'The font has no layout tables.');
        $codePoints = array_map(static fn (string $character): int => mb_ord($character, 'UTF-8'), mb_str_split($text, 1, 'UTF-8') ?: []);
        $shaped = [];

        foreach (FontShaper::shape($asset, $codePoints, null, $language, $features) as $glyph) {
            $shaped[] = [$glyph->glyphId, $asset->widthForGlyphId($glyph->glyphId), $glyph->kerning, $glyph->codePoints];
        }

        return $shaped;
    }
}
