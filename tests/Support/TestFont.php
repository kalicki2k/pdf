<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Support;

use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Font\TrueTypeFontAsset;
use Kalle\Pdf\Internal\Font\TrueTypeFontReader;
use Kalle\Pdf\Internal\Text\FontShaper;

/**
 * Shapes text with fonts that {@see TrueTypeFixture} builds and whose layout tables come from
 * {@see OpenTypeLayoutFixture}. Every font knows the characters of its glyph list alone, so a table can be
 * checked against exactly what a text needs.
 */
final class TestFont
{
    /**
     * The glyphs that carry a character, by code point: space, A B C D, f i l, a combining acute accent
     * and V W.
     */
    public const array GLYPH_IDS = [
        0x20 => 8,
        0x41 => 1,
        0x42 => 2,
        0x43 => 3,
        0x44 => 4,
        0x66 => 5,
        0x69 => 6,
        0x6C => 7,
        0x0301 => 9,
        0x56 => 10,
        0x57 => 11,
    ];

    /**
     * The advance widths of the glyphs, by glyph id: the characters of {@see $GLYPH_IDS} first, then the
     * ligatures fi, ff and ffi, another A, B and accent.
     */
    public const array WIDTHS = [0, 600, 600, 600, 600, 350, 280, 280, 250, 0, 650, 900, 600, 600, 900, 600, 600, 0];

    public const int SPACE = 8;

    public const int A = 1;

    public const int B = 2;

    public const int C = 3;

    public const int D = 4;

    public const int F = 5;

    public const int I = 6;

    public const int L = 7;

    public const int ACCENT = 9;

    public const int V = 10;

    public const int W = 11;

    public const int FI = 12;

    public const int FF = 13;

    public const int FFI = 14;

    public const int ANOTHER_A = 15;

    public const int ANOTHER_B = 16;

    public const int ANOTHER_ACCENT = 17;

    /** A combining acute accent, the mark of the test glyphs. */
    public const string MARK = "\u{0301}";

    public static function removeWrittenFiles(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }

    /**
     * A GSUB table. Its lookups are numbered as the features name them, then those that only rules name.
     *
     * @param array<string, array<string, array{type: int, subtables: list<string>, flag?: int, markFilteringSet?: int}>> $features tag => named lookups
     * @param array<string, array{type: int, subtables: list<string>, flag?: int, markFilteringSet?: int}> $unreferenced lookups that only rules name
     * @param null|array<string, array{features?: list<string>, required?: null|string, languages?: array<string, array{features?: list<string>, required?: null|string}>}> $scripts scripts by tag with the features and the required feature of their default language, which they lack without both, and their other language systems by tag
     */
    public static function substitution(array $features, ?string $requiredFeature = null, array $unreferenced = [], ?array $scripts = null): string
    {
        return OpenTypeLayoutFixture::layoutTable($features, $requiredFeature, $unreferenced, $scripts)['table'];
    }

    /**
     * A GPOS table. Its lookups are numbered as the features name them, then those that only rules name.
     *
     * @param array<string, array<string, array{type: int, subtables: list<string>, flag?: int, markFilteringSet?: int}>> $features tag => named lookups
     * @param array<string, array{type: int, subtables: list<string>, flag?: int, markFilteringSet?: int}> $unreferenced lookups that only rules name
     * @param null|array<string, array{features?: list<string>, required?: null|string, languages?: array<string, array{features?: list<string>, required?: null|string}>}> $scripts scripts by tag with the features and the required feature of their default language, which they lack without both, and their other language systems by tag
     */
    public static function positioning(array $features, ?string $requiredFeature = null, array $unreferenced = [], ?array $scripts = null): string
    {
        return OpenTypeLayoutFixture::layoutTable($features, $requiredFeature, $unreferenced, $scripts)['table'];
    }

    /**
     * A GDEF table for the test glyphs: the accents are marks, the ligatures are ligatures, the other
     * glyphs are base glyphs. The accents belong to two mark attachment classes, and another accent forms
     * the first mark filtering set.
     */
    public static function glyphClasses(): string
    {
        return OpenTypeLayoutFixture::glyphDefinition(
            OpenTypeLayoutFixture::classDefinition([
                1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1, 6 => 1, 7 => 1, 8 => 1, 9 => 3,
                10 => 1, 11 => 1, 12 => 2, 13 => 2, 14 => 2, 15 => 1, 16 => 1, 17 => 3,
            ]),
            OpenTypeLayoutFixture::classDefinition([9 => 1, 17 => 2]),
            [OpenTypeLayoutFixture::coverage([17])]
        );
    }

    /**
     * Two glyph classes of the test glyphs for rules that match by class: A and C, and B and D.
     */
    public static function classes(): string
    {
        return OpenTypeLayoutFixture::classDefinition([1 => 1, 2 => 2, 3 => 1, 4 => 2]);
    }

    /**
     * The ligature lookup of the test font: ffi, ff and fi, the longest first.
     *
     * @return array{type: int, subtables: list<string>, flag?: int, markFilteringSet?: int}
     */
    public static function ligatures(): array
    {
        return ['type' => 4, 'subtables' => [OpenTypeLayoutFixture::ligatures(
            OpenTypeLayoutFixture::coverage([self::F]),
            [[[self::FFI, [self::F, self::I]], [self::FF, [self::F]], [self::FI, [self::I]]]]
        )]];
    }

    /**
     * A positioning lookup of pairs: the advance of the first glyph of a pair changes by its value when the
     * second one follows it.
     *
     * @param list<array{0: int, 1: int, 2: int}> $pairs first glyph, second glyph and the change of the advance
     *
     * @return array{type: int, subtables: list<string>}
     */
    public static function kerning(array $pairs): array
    {
        $pairSets = [];

        foreach ($pairs as [$first, $second, $value]) {
            $pairSets[$first][] = [$second, [$value], []];
        }

        return [
            'type' => 2,
            'subtables' => [OpenTypeLayoutFixture::pairPosition(
                OpenTypeLayoutFixture::coverage(array_keys($pairSets)),
                0x0004,
                0x0000,
                array_values($pairSets)
            )],
        ];
    }

    /**
     * A font file of the test glyphs with the given layout tables.
     *
     * @param array<string, string> $tables by tag, such as GSUB, GPOS, GDEF and `kern`
     * @param null|array<int, int> $glyphIds by code point; those of {@see $GLYPH_IDS} when null
     * @param null|list<string> $outlines the data of each glyph of the `glyf` table, by glyph id; the glyphs have none without them
     * @param null|array{ascent:int, descent:int, lineGap:int, capHeight:int, xHeight:int, strikeoutPosition:int, strikeoutThickness:int, underlinePosition:int, underlineThickness:int, useTypoMetrics?:bool, hhea?:array{ascent:int, descent:int, lineGap:int}, win?:array{ascent:int, descent:int}} $vertical the vertical values, which go into the `OS/2` and `post` tables
     */
    public static function write(array $tables = [], ?array $glyphIds = null, int $unitsPerEm = 1000, ?array $outlines = null, ?array $vertical = null): string
    {
        $glyphIds ??= self::GLYPH_IDS;
        $widths = self::WIDTHS;

        // Every glyph of the font needs a width, whoever gives it a number above the test glyphs.
        while ($glyphIds !== [] && count($widths) <= max($glyphIds)) {
            $widths[] = 600;
        }

        return TrueTypeFixture::write('TestFont', $glyphIds, $widths, $unitsPerEm, [4], $vertical, $tables, $outlines);
    }

    /**
     * A font of the test glyphs at a place on the axes of a variable font.
     *
     * @param array<string, string> $tables by tag
     * @param array<string, float> $axisValues by tag; without them the font is its default instance
     * @param null|list<string> $outlines the data of each glyph, by glyph id
     * @param null|array{ascent:int, descent:int, lineGap:int, capHeight:int, xHeight:int, strikeoutPosition:int, strikeoutThickness:int, underlinePosition:int, underlineThickness:int, useTypoMetrics?:bool, hhea?:array{ascent:int, descent:int, lineGap:int}, win?:array{ascent:int, descent:int}} $vertical the vertical values, which go into the `OS/2` and `post` tables
     */
    public static function variableFont(array $tables, array $axisValues = [], ?array $outlines = null, ?array $vertical = null): TrueTypeFontAsset
    {
        return TrueTypeFontReader::fromPath(self::write($tables, null, 1000, $outlines, $vertical), null, $axisValues);
    }

    /**
     * The glyphs a text is shown as, with the code points each of them stands for.
     *
     * @param array<string, string> $tables by tag, such as GSUB, GPOS, GDEF and `kern`
     * @param null|array<int, int> $glyphIds by code point; those of {@see $GLYPH_IDS} when null
     * @param string $language the language of the text as a BCP 47 tag
     * @param array<string, bool> $features the OpenType features the text asks for by tag
     *
     * @return list<array{0: int, 1: list<int>}>
     */
    public static function glyphs(array $tables, string $text, ?array $glyphIds = null, string $language = '', array $features = []): array
    {
        $glyphs = [];

        foreach (self::shape($tables, $text, $glyphIds, 1000, $language, $features) as [$glyphId, , , $codePoints]) {
            $glyphs[] = [$glyphId, $codePoints];
        }

        return $glyphs;
    }

    /**
     * The glyphs of a text with their kerning and their offset, in thousandths of the font size.
     *
     * @param array<string, string> $tables by tag
     * @param null|array<int, int> $glyphIds by code point
     * @param string $language the language of the text as a BCP 47 tag
     * @param array<string, bool> $features the OpenType features the text asks for by tag
     *
     * @return list<array{0: int, 1: float, 2: float}>
     */
    public static function adjustments(array $tables, string $text, ?array $glyphIds = null, int $unitsPerEm = 1000, string $language = '', array $features = []): array
    {
        $adjustments = [];

        foreach (self::shape($tables, $text, $glyphIds, $unitsPerEm, $language, $features) as [$glyphId, $kerning, $offset]) {
            $adjustments[] = [$glyphId, $kerning, $offset];
        }

        return $adjustments;
    }

    /**
     * The characters of a text as the font shows them, with the code points each of them stands for.
     *
     * @param array<int, int> $glyphIds by code point
     *
     * @return list<array{0: int, 1: list<int>}>
     */
    public static function characters(array $glyphIds, string $text): array
    {
        $characters = [];
        $font = self::font([], $glyphIds);

        foreach (FontShaper::characters($font, self::codePoints($text)) as $character) {
            $characters[] = [$character['character'], $character['codePoints']];
        }

        return $characters;
    }

    /**
     * @param array<string, string> $tables by tag
     * @param null|array<int, int> $glyphIds by code point
     * @param string $language the language of the text as a BCP 47 tag
     * @param array<string, bool> $features the OpenType features the text asks for by tag
     *
     * @return list<array{0: int, 1: float, 2: float, 3: list<int>}> glyph, kerning, offset and code points
     */
    public static function shape(array $tables, string $text, ?array $glyphIds = null, int $unitsPerEm = 1000, string $language = '', array $features = []): array
    {
        $shaped = [];
        $font = self::font($tables, $glyphIds, $unitsPerEm);

        foreach (FontShaper::shape($font, self::codePoints($text), null, $language, $features) as $glyph) {
            $shaped[] = [$glyph->glyphId, $glyph->kerning, $glyph->offset, $glyph->codePoints];
        }

        return $shaped;
    }

    /**
     * @return list<int>
     */
    public static function codePoints(string $text): array
    {
        return array_map(
            static fn (string $character): int => mb_ord($character, 'UTF-8'),
            mb_str_split($text, 1, 'UTF-8') ?: []
        );
    }

    /**
     * @param array<string, string> $tables by tag
     * @param null|array<int, int> $glyphIds by code point
     */
    private static function font(array $tables, ?array $glyphIds, int $unitsPerEm = 1000): TrueTypeFontAsset
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(self::write($tables, $glyphIds, $unitsPerEm));

        return $store->snapshot()->fontFor($reference);
    }
}
