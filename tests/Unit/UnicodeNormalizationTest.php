<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Text\UnicodeNormalization;
use PHPUnit\Framework\TestCase;

final class UnicodeNormalizationTest extends TestCase
{
    public function testTheCombiningClassOrdersTheMarksOfACluster(): void
    {
        self::assertSame(230, UnicodeNormalization::combiningClass(0x301));
        self::assertSame(220, UnicodeNormalization::combiningClass(0x323));
        self::assertSame(232, UnicodeNormalization::combiningClass(0x315));
        self::assertSame(0, UnicodeNormalization::combiningClass(0x41));
    }

    public function testAMarkIsKnownByItsCategoryAlone(): void
    {
        // The combining grapheme joiner orders nothing but is a mark, while the vowel jamo of Hangul
        // carries a combining class without being a mark.
        self::assertTrue(UnicodeNormalization::isMark(0x301));
        self::assertTrue(UnicodeNormalization::isMark(0x34F));
        self::assertFalse(UnicodeNormalization::isMark(0x1161));
        self::assertFalse(UnicodeNormalization::isMark(0x41));
    }

    public function testACharacterDecomposesIntoItsParts(): void
    {
        self::assertSame([0x65, 0x301], UnicodeNormalization::decompose(0xE9));
        self::assertSame([0x1EB9, 0x302], UnicodeNormalization::decompose(0x1EC7));
        self::assertSame([0xC5, 0], UnicodeNormalization::decompose(0x212B));
        self::assertSame([0x1100, 0x1161], UnicodeNormalization::decompose(0xAC00));
        self::assertSame([0xAC00, 0x11A8], UnicodeNormalization::decompose(0xAC01));
        self::assertNull(UnicodeNormalization::decompose(0x41));
    }

    public function testTwoCharactersComposeIntoOne(): void
    {
        self::assertSame(0xE9, UnicodeNormalization::compose(0x65, 0x301));
        self::assertSame(0xAC00, UnicodeNormalization::compose(0x1100, 0x1161));
        self::assertSame(0xAC01, UnicodeNormalization::compose(0xAC00, 0x11A8));
        self::assertNull(UnicodeNormalization::compose(0x302, 0x301));
    }

    public function testWhatDecomposesIntoTwoCharactersComposesAgain(): void
    {
        // The accented letters of Latin-1 and Latin Extended-A.
        for ($codePoint = 0xC0; $codePoint <= 0x17F; $codePoint++) {
            $parts = UnicodeNormalization::decompose($codePoint);

            if ($parts === null || $parts[1] === 0) {
                continue;
            }

            self::assertSame($codePoint, UnicodeNormalization::compose($parts[0], $parts[1]), sprintf('U+%04X', $codePoint));
        }
    }

    public function testACharacterThatNormalizationFormCNeverComposesAgainIsNotComposed(): void
    {
        // The Indic क़ is made of क and the nukta, which never compose again.
        self::assertSame([0x915, 0x93C], UnicodeNormalization::decompose(0x958));
        self::assertNull(UnicodeNormalization::compose(0x915, 0x93C));
    }

    public function testTheJamoThatASyllableOfHangulIsMadeOf(): void
    {
        // 한 and 힣, the first and the last syllable with a trailing jamo, and 가 without one.
        self::assertSame([0x1112, 0x1161, 0x11AB], UnicodeNormalization::jamo(0xD55C));
        self::assertSame([0x1112, 0x1175, 0x11C2], UnicodeNormalization::jamo(0xD7A3));
        self::assertSame([0x1100, 0x1161, 0], UnicodeNormalization::jamo(0xAC00));
    }

    public function testTheJamoOfHangulAreKnownByTheirRanges(): void
    {
        // The jamo of the precomposed syllables and those of the old Hangul count; the vowel filler of a
        // syllable without one, U+11A7, is a vowel jamo.
        self::assertTrue(UnicodeNormalization::isLeadingJamo(0x1100));
        self::assertTrue(UnicodeNormalization::isLeadingJamo(0xA960));
        self::assertTrue(UnicodeNormalization::isVowelJamo(0x1160));
        self::assertTrue(UnicodeNormalization::isVowelJamo(0x11A7));
        self::assertTrue(UnicodeNormalization::isVowelJamo(0xD7B0));
        self::assertTrue(UnicodeNormalization::isTrailingJamo(0x11A8));
        self::assertTrue(UnicodeNormalization::isTrailingJamo(0xD7CB));

        self::assertFalse(UnicodeNormalization::isLeadingJamo(0x1161));
        self::assertFalse(UnicodeNormalization::isVowelJamo(0x11A8));
        self::assertFalse(UnicodeNormalization::isTrailingJamo(0x11A7));
        self::assertFalse(UnicodeNormalization::isLeadingJamo(0x41));
    }

    public function testASyllableOfHangulIsKnownByItsRange(): void
    {
        self::assertTrue(UnicodeNormalization::isSyllable(0xAC00));
        self::assertTrue(UnicodeNormalization::isSyllable(0xD7A3));

        self::assertFalse(UnicodeNormalization::isSyllable(0xABFF));
        self::assertFalse(UnicodeNormalization::isSyllable(0xD7A4));
    }

    public function testTheCanonicalFormOfCharactersTakesThemApartAndOrdersTheirMarks(): void
    {
        // ệ is e with a dot below and a circumflex, whose combining class is the higher one, so it comes last.
        self::assertSame([0x65, 0x323, 0x302], UnicodeNormalization::canonicalForm([0x1EC7]));
        self::assertSame([0x65, 0x323, 0x302], UnicodeNormalization::canonicalForm([0x65, 0x302, 0x323]));

        // A syllable of Hangul is made of its jamo, and a letter of its own stays as it is.
        self::assertSame([0x1100, 0x1161, 0x11A8], UnicodeNormalization::canonicalForm([0xAC01]));
        self::assertSame([0x41, 0x42], UnicodeNormalization::canonicalForm([0x41, 0x42]));

        // A letter behind a mark belongs to the next cluster and keeps its place.
        self::assertSame([0x65, 0x301, 0x61], UnicodeNormalization::canonicalForm([0x65, 0x301, 0x61]));
    }

    public function testACharacterThatIsDefaultIgnorable(): void
    {
        self::assertTrue(UnicodeNormalization::isDefaultIgnorable(0xAD));
        self::assertTrue(UnicodeNormalization::isDefaultIgnorable(0x34F));
        self::assertTrue(UnicodeNormalization::isDefaultIgnorable(0x200D));
        self::assertTrue(UnicodeNormalization::isDefaultIgnorable(0xFE0F));
        self::assertTrue(UnicodeNormalization::isDefaultIgnorable(0xFEFF));
        self::assertFalse(UnicodeNormalization::isDefaultIgnorable(0x41));
        self::assertFalse(UnicodeNormalization::isDefaultIgnorable(0xA0));

        // The fillers of Hangul are default ignorable by the Unicode standard and shown all the same.
        self::assertFalse(UnicodeNormalization::isDefaultIgnorable(0x115F));
        self::assertFalse(UnicodeNormalization::isDefaultIgnorable(0x1160));
        self::assertFalse(UnicodeNormalization::isDefaultIgnorable(0x3164));
        self::assertFalse(UnicodeNormalization::isDefaultIgnorable(0xFFA0));
    }
}
