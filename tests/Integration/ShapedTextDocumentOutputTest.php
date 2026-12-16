<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\Tests\Support\OpenTypeLayoutFixture as Layout;
use Kalle\Pdf\Tests\Support\TestFont as Font;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class ShapedTextDocumentOutputTest extends TestCase
{
    protected function tearDown(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }

    public function testOutputCarriesTheLigaturesTheKerningAndTheDecomposedCharactersOfAFont(): void
    {
        // The font has e and the acute accent but no é, which it shows as the two of them.
        $tables = [
            'GSUB' => Font::substitution(['liga' => ['pair' => Font::ligatures()]]),
            'GPOS' => Font::positioning(['kern' => ['pair' => Font::kerning([[Font::A, Font::B, -100]])]]),
            'GDEF' => Font::glyphClasses(),
        ];
        $document = new Document();
        $font = $document->registerFont(Font::write($tables, Font::GLYPH_IDS + [0x65 => 20]));
        $page = $document->addPage();
        $page->drawText('fi', 50, 780, 12.0, TextOptions::withFont($font));
        $page->drawText('AB', 50, 760, 12.0, TextOptions::withFont($font));
        $page->drawText('é', 50, 740, 12.0, TextOptions::withFont($font));

        $output = $document->output();

        // The subset holds the glyphs that are drawn alone, numbered by the characters of the text in their
        // order: A, B, the ligature fi for f and i, and e for é; the accent comes behind them.
        self::assertSame($output, $document->output());
        self::assertStringContainsString("BT\n/F1 12 Tf\n50 780 Td\n<0003> Tj\nET\n", $output);
        self::assertStringContainsString("BT\n/F1 12 Tf\n50 760 Td\n[<0001> 100 <0002>] TJ\nET\n", $output);
        self::assertStringContainsString("BT\n/F1 12 Tf\n50 740 Td\n<00040005> Tj\nET\n", $output);

        // Every glyph that is drawn has its width, the accent without a character of its own included.
        self::assertStringContainsString('/W [ 1 [600] 2 [600] 3 [600] 4 [600] 5 [0] ]', $output);

        // The ligature maps to both of its characters. The e and the accent that show é stand for e and the
        // accent, which make up é when composed.
        self::assertStringContainsString("<0001> <0041>\n", $output);
        self::assertStringContainsString("<0002> <0042>\n", $output);
        self::assertStringContainsString("<0003> <00660069>\n", $output);
        self::assertStringContainsString("<0004> <0065>\n", $output);
        self::assertStringContainsString("<0005> <0301>\n", $output);
    }

    public function testAGlyphThatShowsALetterAndAnAccentedLetterStandsForTheLetter(): void
    {
        // The font takes Å apart into A and a ring by its ccmp feature, although it has Å.
        $apart = ['type' => 2, 'subtables' => [Layout::multiple(Layout::coverage([15]), [[Font::A, 18]])]];
        $tables = ['GSUB' => Font::substitution(['ccmp' => ['apart' => $apart]])];
        // The subset numbers its glyphs by the characters of the text, the space and A, which comes behind
        // them as the glyph of a ring that no character of the text names.
        $withRing = Font::GLYPH_IDS + [0xC5 => 15, 0x30A => 18];

        // The ring is a character of the font, so each glyph stands for its own character.
        $output = self::pdfOf($tables, $withRing, 'Å A');

        self::assertStringContainsString("<0002000300010002> Tj\n", $output);
        self::assertStringContainsString("<0002> <0041>\n", $output);
        self::assertStringContainsString("<0003> <030A>\n", $output);
        self::assertStringNotContainsString("<00C5>", $output);

        // Without a character of its own, the ring stands for nothing and A keeps the letter of the plain A
        // behind it; on its own, A stands for Å. A zero-width space, which shows no glyph, gives the ring its
        // number in the font.
        $withoutRing = Font::GLYPH_IDS + [0xC5 => 15, 0x200B => 18];

        $output = self::pdfOf($tables, $withoutRing, 'Å A');

        self::assertStringContainsString("<0002> <0041>\n", $output);
        self::assertStringNotContainsString("<00C5>", $output);
        self::assertStringNotContainsString("<0003> <", $output);

        $output = self::pdfOf($tables, $withoutRing, 'Å');

        self::assertStringContainsString("<00010002> Tj\n", $output);
        self::assertStringContainsString("<0001> <00C5>\n", $output);
    }

    public function testACharacterWhoseGlyphIsSharedStandsForTheCharactersOfItsGlyphs(): void
    {
        // The font shows ǅ as D and ž and Ǆ as D and Ž by its ccmp feature. D with a caron is not made of
        // them in the sense of the standard, so they only stand in when something else needs their D.
        $apart = ['type' => 2, 'subtables' => [Layout::multiple(Layout::coverage([21, 22]), [[Font::D, 19], [Font::D, 18]])]];
        $tables = ['GSUB' => Font::substitution(['ccmp' => ['apart' => $apart]])];
        $glyphIds = Font::GLYPH_IDS + [0x64 => 20, 0x17D => 18, 0x17E => 19, 0x1C5 => 21, 0x1C4 => 22];

        // On its own, the character keeps its first glyph and the other one shows nothing.
        $output = self::pdfOf($tables, $glyphIds, "\u{01C5}");

        self::assertStringContainsString("<00010002> Tj\n", $output);
        self::assertStringContainsString("<0001> <01C5>\n", $output);
        self::assertStringNotContainsString("<0002> <", $output);

        // Next to a plain D that claims the glyph, both glyphs stand for their characters, which read Dž. The
        // subset numbers the glyphs by the characters of the text: the space, the D and the ž.
        $output = self::pdfOf($tables, $glyphIds, "\u{01C5} D");

        self::assertStringContainsString("<0002000300010002> Tj\n", $output);
        self::assertStringContainsString("<0002> <0044>\n", $output);
        self::assertStringContainsString("<0003> <017E>\n", $output);
        self::assertStringNotContainsString("<01C5>", $output);

        // Two characters that claim the glyph for themselves come apart in the same way.
        $output = self::pdfOf($tables, $glyphIds, "\u{01C4} \u{01C5}");

        self::assertStringContainsString("<00020003000100020004> Tj\n", $output);
        self::assertStringContainsString("<0002> <0044>\n", $output);
        self::assertStringContainsString("<0003> <017D>\n", $output);
        self::assertStringContainsString("<0004> <017E>\n", $output);

        // A plain ž behind it claims the second glyph, which would show itself behind the character.
        $output = self::pdfOf($tables, $glyphIds, "\u{01C5} \u{017E}");

        self::assertStringContainsString("<0003000200010002> Tj\n", $output);
        self::assertStringContainsString("<0002> <017E>\n", $output);
        self::assertStringContainsString("<0003> <0044>\n", $output);
        self::assertStringNotContainsString("<01C5>", $output);
    }

    public function testACharacterThatShowsNoGlyphLeavesNoTraceInTheOutput(): void
    {
        $kerning = Font::kerning([[Font::A, Font::B, -100]]);
        $document = new Document();
        $font = $document->registerFont(Font::write(['GPOS' => Font::positioning(['kern' => ['pair' => $kerning]])], Font::GLYPH_IDS + [0xAD => 15]));
        $page = $document->addPage();
        $page->drawText("A\u{00AD}B", 50, 780, 12.0, TextOptions::withFont($font));
        $page->drawText("\u{00AD}", 50, 760, 12.0, TextOptions::withFont($font));

        // The soft hyphen shows no glyph although the font has one, and the kerning of the pair around it applies.
        $output = $document->output();

        self::assertSame("BT\n/F1 12 Tf\n50 780 Td\n[<0001> 100 <0002>] TJ\nET\n", self::contentStream($output));

        // The subset holds A and B alone.
        self::assertStringContainsString('/W [ 1 [600] 2 [600] ]', $output);
    }

    public function testAFontOfAnotherNumberOfUnitsPerEmStatesItsWidthsAndKerningExactly(): void
    {
        // The font has 2048 units per em: its glyphs of 600 units are 292.96875 thousandths of the em wide and
        // it kerns A and B by 150 units, which are 73.2421875 thousandths. A PDF states both with two decimals.
        $kerning = Font::kerning([[Font::A, Font::B, -150]]);
        $tables = ['GPOS' => Font::positioning(['kern' => ['pair' => $kerning]])];
        $document = new Document();
        $font = $document->registerFont(Font::write($tables, null, 2048));
        $document->addPage()->drawText('AB', 50, 780, 12.0, TextOptions::withFont($font));

        $output = $document->output();

        self::assertSame("BT\n/F1 12 Tf\n50 780 Td\n[<0001> 73.24 <0002>] TJ\nET\n", self::contentStream($output));
        self::assertStringContainsString('/W [ 1 [292.97] 2 [292.97] ]', $output);

        // The text is measured with the exact widths, stated in points with four decimals: 512.6953125 thousandths
        // of the font size are 6.15234375 points.
        self::assertEqualsWithDelta(6.15234375, $document->measureTextWidth('AB', 12.0, TextOptions::withFont($font)), 0.0001);
    }

    public function testTwoCharactersThatOneGlyphShowsDoNotConflict(): void
    {
        // A space and a no-break space that the font shows with one glyph.
        $document = new Document();
        $font = $document->registerFont(Font::write([], Font::GLYPH_IDS + [0xA0 => Font::SPACE]));
        $page = $document->addPage();
        $page->drawText('A B', 50, 780, 12.0, TextOptions::withFont($font));
        $page->drawText("A\u{A0}B", 50, 760, 12.0, TextOptions::withFont($font));

        $output = $document->output();

        self::assertSame(2, substr_count($output, "<000200010003> Tj\n"));

        // The glyph keeps the characters of its first use.
        self::assertSame(1, substr_count($output, "<0001> <0020>\n"));
    }

    /**
     * The PDF of a document of one page that shows a text with a font of the test glyphs.
     *
     * @param array<string, string> $tables by tag
     * @param array<int, int> $glyphIds by code point
     */
    private static function pdfOf(array $tables, array $glyphIds, string $text): string
    {
        $document = new Document();
        $font = $document->registerFont(Font::write($tables, $glyphIds));
        $document->addPage()->drawText($text, 50, 780, 12.0, TextOptions::withFont($font));

        return $document->output();
    }

    /**
     * The content stream of the one page of a document, which the writer stores without compression.
     */
    private static function contentStream(string $output): string
    {
        if (preg_match('/stream\n(BT.*?)endstream/s', $output, $match) !== 1) {
            self::fail('The content stream is missing.');
        }

        return $match[1];
    }
}
