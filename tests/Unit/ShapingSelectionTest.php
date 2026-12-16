<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Tests\Support\OpenTypeLayoutFixture as Layout;
use Kalle\Pdf\Tests\Support\TestFont as Font;
use PHPUnit\Framework\TestCase;

/**
 * Which features of the layout tables of a font a text gets: those of the script it is written in, for the
 * language it is in, and those it asks for itself.
 */
final class ShapingSelectionTest extends TestCase
{
    private const string CYRILLIC_A = "\u{0410}";

    private const string DEVANAGARI_KA = "\u{0915}";

    protected function tearDown(): void
    {
        Font::removeWrittenFiles();
    }

    public function testTheLocalizedFormsOfTheScriptOfTheTextApply(): void
    {
        $table = Font::substitution([
            'locl:latin' => ['latinForm' => self::form(Font::A, Font::ANOTHER_A)],
            'locl:cyrillic' => ['cyrillicForm' => self::form(Font::A, Font::D)],
        ], null, [], [
            'latn' => ['features' => ['locl:latin']],
            'cyrl' => ['features' => ['locl:cyrillic']],
        ]);

        self::assertSame([[Font::ANOTHER_A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A'));
        self::assertSame([[Font::D, [0x410]]], Font::glyphs(['GSUB' => $table], self::CYRILLIC_A, self::glyphs()));
    }

    public function testATextOfTwoScriptsIsShapedScriptByScript(): void
    {
        // The space between the two letters follows the first one in its script.
        $table = Font::substitution([
            'locl:latin' => ['latinForm' => self::form(Font::A, Font::ANOTHER_A)],
            'locl:cyrillic' => ['cyrillicForm' => self::form(Font::A, Font::D)],
        ], null, [], [
            'latn' => ['features' => ['locl:latin']],
            'cyrl' => ['features' => ['locl:cyrillic']],
        ]);

        self::assertSame(
            [[Font::ANOTHER_A, [0x41]], [Font::SPACE, [0x20]], [Font::D, [0x410]]],
            Font::glyphs(['GSUB' => $table], 'A '.self::CYRILLIC_A, self::glyphs())
        );
    }

    public function testACharacterOfNoScriptOfItsOwnTakesTheScriptOfTheText(): void
    {
        // A digit belongs to no script: after a Latin letter it is Latin text too, and before the first letter
        // of the text it takes the script of that one. Alone it has none, and a font's script for no script in
        // particular, which here lists no features, shapes it.
        $table = Font::substitution(['locl' => ['form' => self::form(Font::B, Font::D)]], null, [], [
            'latn' => ['features' => ['locl']],
            'DFLT' => [],
        ]);
        $glyphIds = self::glyphs([0x31 => Font::B]);

        self::assertSame([[Font::A, [0x41]], [Font::D, [0x31]]], Font::glyphs(['GSUB' => $table], 'A1', $glyphIds));
        self::assertSame([[Font::D, [0x31]], [Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], '1A', $glyphIds));
        self::assertSame([[Font::B, [0x31]]], Font::glyphs(['GSUB' => $table], '1', $glyphIds));
    }

    public function testTheDefaultScriptsTakeThePlaceOfAScriptTheFontLacks(): void
    {
        $features = ['locl' => ['form' => self::form(Font::A, Font::ANOTHER_A)]];

        foreach (['DFLT', 'dflt', 'latn'] as $tag) {
            $table = Font::substitution($features, null, [], [$tag => ['features' => ['locl']]]);

            self::assertSame([[Font::ANOTHER_A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A'), $tag);
        }

        // A font that holds only the script of another text shapes the text with that script as well.
        $table = Font::substitution($features, null, [], ['latn' => ['features' => ['locl']]]);

        self::assertSame([[Font::ANOTHER_A, [0x410]]], Font::glyphs(['GSUB' => $table], self::CYRILLIC_A, self::glyphs()));
    }

    public function testAScriptOfSeveralTagsTakesTheNewestOneTheFontHas(): void
    {
        // Devanagari is `deva` in old fonts and `dev2` in new ones; a layout tries a tag with the number 3 first,
        // which is why the font may hold it as well.
        $table = Font::substitution([
            'locl:old' => ['form' => self::form(Font::A, Font::D)],
            'locl:new' => ['newForm' => self::form(Font::A, Font::ANOTHER_A)],
            'locl:newest' => ['newestForm' => self::form(Font::A, Font::C)],
        ], null, [], [
            'deva' => ['features' => ['locl:old']],
            'dev2' => ['features' => ['locl:new']],
            'dev3' => ['features' => ['locl:newest']],
        ]);
        $text = self::DEVANAGARI_KA;
        $glyphIds = self::glyphs([0x915 => Font::A]);

        self::assertSame([[Font::C, [0x915]]], Font::glyphs(['GSUB' => $table], $text, $glyphIds));

        $table = Font::substitution(['locl:old' => ['form' => self::form(Font::A, Font::D)]], null, [], ['deva' => ['features' => ['locl:old']]]);

        self::assertSame([[Font::D, [0x915]]], Font::glyphs(['GSUB' => $table], $text, $glyphIds));
    }

    public function testTheLanguageOfTheTextSelectsTheLanguageSystem(): void
    {
        $table = Font::substitution(['locl' => ['form' => self::form(Font::A, Font::ANOTHER_A)]], null, [], [
            'latn' => ['languages' => ['TRK ' => ['features' => ['locl']]]],
        ]);

        // A script without a default language system gives a text of other languages nothing.
        self::assertSame([[Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A'));
        self::assertSame([[Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A', null, 'de'));
        self::assertSame([[Font::ANOTHER_A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A', null, 'tr'));
        self::assertSame([[Font::ANOTHER_A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A', null, 'tr-TR'));
    }

    public function testALanguageTheScriptDoesNotListTakesItsDefaultForms(): void
    {
        $table = Font::substitution([
            'liga' => ['ligatures' => Font::ligatures()],
            'locl' => ['form' => self::form(Font::A, Font::ANOTHER_A)],
        ], null, [], [
            'latn' => ['features' => ['liga'], 'languages' => ['CAT ' => ['features' => ['liga', 'locl']]]],
        ]);

        self::assertSame([[Font::A, [0x41]], [Font::FI, [0x66, 0x69]]], Font::glyphs(['GSUB' => $table], 'Afi'));
        self::assertSame([[Font::ANOTHER_A, [0x41]], [Font::FI, [0x66, 0x69]]], Font::glyphs(['GSUB' => $table], 'Afi', null, 'ca'));
        self::assertSame([[Font::ANOTHER_A, [0x41]], [Font::FI, [0x66, 0x69]]], Font::glyphs(['GSUB' => $table], 'Afi', null, 'ca-ES'));

        self::assertSame([[Font::ANOTHER_A, [0x41]], [Font::FI, [0x66, 0x69]]], Font::glyphs(['GSUB' => $table], 'Afi', null, 'CA-ES-valencia'));

        // Romanian has a language system of its own, which the script does not list.
        self::assertSame([[Font::A, [0x41]], [Font::FI, [0x66, 0x69]]], Font::glyphs(['GSUB' => $table], 'Afi', null, 'ro'));
    }

    public function testALanguageSystemTaggedDfltTakesThePlaceOfTheDefaultOne(): void
    {
        $table = Font::substitution(['locl' => ['form' => self::form(Font::A, Font::ANOTHER_A)]], null, [], [
            'latn' => ['languages' => ['dflt' => ['features' => ['locl']]]],
        ]);

        self::assertSame([[Font::ANOTHER_A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A'));
    }

    public function testAFeatureTheTextAsksForIsApplied(): void
    {
        $table = Font::substitution(['tnum' => ['tabular' => self::form(Font::A, Font::ANOTHER_A)]]);

        self::assertSame([[Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A'));
        self::assertSame([[Font::ANOTHER_A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A', null, '', ['tnum' => true]));
    }

    public function testADefaultFeatureTheTextSwitchesOffIsNotApplied(): void
    {
        $table = Font::substitution(['liga' => ['ligatures' => Font::ligatures()]]);

        self::assertSame([[Font::FI, [0x66, 0x69]]], Font::glyphs(['GSUB' => $table], 'fi'));
        self::assertSame([[Font::F, [0x66]], [Font::I, [0x69]]], Font::glyphs(['GSUB' => $table], 'fi', null, '', ['liga' => false]));
    }

    public function testTheRequiredFeatureIsAppliedThoughTheTextSwitchesItsTagOff(): void
    {
        $table = Font::substitution(['ss01' => ['set' => self::form(Font::B, Font::D)]], 'ss01');

        self::assertSame([[Font::D, [0x42]]], Font::glyphs(['GSUB' => $table], 'B', null, '', ['ss01' => false]));
    }

    public function testRequiredVariantsActBeforeTheOtherFeatures(): void
    {
        // The lookup list has the lookup of the ligatures first, which in its order would find nothing to
        // substitute in A before the required variant turns A into B.
        $table = Font::substitution([
            'liga' => ['behind' => self::form(Font::B, Font::D)],
            'rvrn' => ['variant' => self::form(Font::A, Font::B)],
        ]);

        self::assertSame([[Font::D, [0x41]]], Font::glyphs(['GSUB' => $table], 'A'));
    }

    public function testTheLegacyKerningStandsInWhereNoPositioningFeatureKerns(): void
    {
        $kerning = ['kern' => ['pair' => ['type' => 1, 'subtables' => [Layout::singlePosition(Layout::coverage([Font::A]), 0x0004, [-30])]]]];
        $legacy = Layout::legacyKern([[Font::A, Font::B, -50]]);

        self::assertSame([[Font::A, -50.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments(['kern' => $legacy], 'AB'));

        // A GPOS table that kerns stands in front of the legacy table.
        $tables = ['GPOS' => Font::positioning($kerning), 'kern' => $legacy];

        self::assertSame([[Font::A, -30.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'AB'));

        // So does one that kerns only the language of the text; a text of another language takes the legacy table.
        $tables['GPOS'] = Font::positioning($kerning, null, [], ['latn' => ['languages' => ['TRK ' => ['features' => ['kern']]]]]);

        self::assertSame([[Font::A, -30.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'AB', null, 1000, 'tr'));
        self::assertSame([[Font::A, -50.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'AB', null, 1000, 'de'));
    }

    /**
     * A single substitution that shows the glyph as another one.
     *
     * @return array{type: int, flag?: int, markFilteringSet?: int, subtables: list<string>}
     */
    private static function form(int $from, int $to): array
    {
        return ['type' => 1, 'subtables' => [Layout::singleByCoverageIndex(Layout::coverage([$from]), [$to])]];
    }

    /**
     * The test glyphs, with Latin A and B for the Cyrillic letters А and В, in the order of the code points.
     *
     * @param array<int, int> $more by code point
     *
     * @return array<int, int>
     */
    private static function glyphs(array $more = []): array
    {
        $glyphIds = $more + [0x410 => Font::A, 0x411 => Font::B] + Font::GLYPH_IDS;
        ksort($glyphIds);

        return $glyphIds;
    }
}
