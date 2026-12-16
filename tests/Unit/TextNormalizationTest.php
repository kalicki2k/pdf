<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Tests\Support\OpenTypeLayoutFixture as Layout;
use Kalle\Pdf\Tests\Support\TestFont as Font;
use PHPUnit\Framework\TestCase;

final class TextNormalizationTest extends TestCase
{
    /** A, B, e, a combining acute accent and é, by code point. */
    private const array ACCENTS = [0x41 => 1, 0x42 => 2, 0x65 => 20, 0x301 => 9, 0xE9 => 21];

    protected function tearDown(): void
    {
        Font::removeWrittenFiles();
    }

    public function testACharacterWithoutMarksBehindItStaysAsItIs(): void
    {
        // Although the font has e and the accent, é stays é when no mark follows.
        self::assertSame([[0xE9, [0xE9]]], Font::characters(self::ACCENTS, 'é'));
    }

    public function testADecomposedCharacterBecomesTheCharacterTheFontHas(): void
    {
        // The first part stands for the code points of the character, which the composed character takes over.
        self::assertSame([[0xE9, [0x65, 0x301]]], Font::characters(self::ACCENTS, "e\u{0301}"));
    }

    public function testADecomposedCharacterStaysInItsPartsWhenTheFontLacksTheComposedOne(): void
    {
        $glyphIds = self::ACCENTS;
        unset($glyphIds[0xE9]);

        // Every character of the text keeps its own code point.
        self::assertSame([[0x65, [0x65]], [0x301, [0x301]]], Font::characters($glyphIds, "e\u{0301}"));
    }

    public function testACharacterTheFontLacksIsTakenApartAsFarAsTheFontHasTheParts(): void
    {
        // ệ is made of ẹ and a circumflex, and ẹ of e and a dot below.
        $downToTheMarks = [0x65 => 20, 0x302 => 22, 0x323 => 23];
        $withEAndDot = $downToTheMarks + [0x1EB9 => 27];

        // In the order of its decomposition, as nothing reorders the parts of a character on its own.
        self::assertSame([[0x65, [0x1EC7]], [0x323, []], [0x302, []]], Font::characters($downToTheMarks, "\u{1EC7}"));

        // The parts stop where the font has them.
        self::assertSame([[0x1EB9, [0x1EC7]], [0x302, []]], Font::characters($withEAndDot, "\u{1EC7}"));

        // Without the circumflex, the font lacks a part at every step and the character stays as it is.
        $notFarEnough = [0x1EC7 => 24, 0x65 => 20, 0x323 => 23];

        self::assertSame([[0x1EC7, [0x1EC7]]], Font::characters($notFarEnough, "\u{1EC7}"));
    }

    public function testAMarkBehindADecomposedCharacterIsOrderedAndJoined(): void
    {
        // ệ with an acute behind it is taken down to e, the dot below and the circumflex. The dot below,
        // which comes last in the decomposition, comes first by its combining class, joins e to ẹ, and the
        // acute stays behind the circumflex, which is of the same class.
        $glyphIds = [0x65 => 20, 0x302 => 22, 0x323 => 23, 0x301 => 9, 0x1EB9 => 27];

        self::assertSame(
            [[0x1EB9, [0x1EC7]], [0x302, []], [0x301, [0x301]]],
            Font::characters($glyphIds, "\u{1EC7}\u{0301}")
        );
    }

    public function testAMarkAtTheStartOfATextStaysOnItsOwn(): void
    {
        self::assertSame([[0x301, [0x301]], [0x41, [0x41]]], Font::characters(self::ACCENTS, "\u{0301}A"));
    }

    public function testMarksAreOrderedByTheirCombiningClass(): void
    {
        // The dot below comes before the acute, whichever came first in the text. The dot does not join e,
        // so e takes the acute back.
        $glyphIds = self::ACCENTS + [0x323 => 23];
        $expected = [[0xE9, [0x65, 0x301]], [0x323, [0x323]]];

        self::assertSame($expected, Font::characters($glyphIds, "e\u{0301}\u{0323}"));
        self::assertSame($expected, Font::characters($glyphIds, "e\u{0323}\u{0301}"));
    }

    public function testAMarkJoinsTheBaseWhileNoMarkOfAHigherClassLiesBetween(): void
    {
        // With ẹ in the font, the dot below joins e first; the acute cannot join ẹ and stays on its own.
        $glyphIds = self::ACCENTS + [0x323 => 23, 0x1EB9 => 27];

        self::assertSame([[0x1EB9, [0x65, 0x323]], [0x301, [0x301]]], Font::characters($glyphIds, "e\u{0301}\u{0323}"));
    }

    public function testAMarkDoesNotJoinOverAMarkOfTheSameClass(): void
    {
        self::assertSame([[0xE9, [0x65, 0x301]], [0x301, [0x301]]], Font::characters(self::ACCENTS, "e\u{0301}\u{0301}"));
    }

    public function testAComposedCharacterWithAMarkBehindItIsTakenApartAndPutTogetherAgain(): void
    {
        // The dot below does not join é, so é comes back as it was, in front of the dot.
        $glyphIds = self::ACCENTS + [0x323 => 23];

        self::assertSame([[0xE9, [0xE9]], [0x323, [0x323]]], Font::characters($glyphIds, "é\u{0323}"));
    }

    public function testACharacterMadeOfOneOtherCharacterShowsItWhenTheFontLacksIt(): void
    {
        // The Angstrom sign is made of Å. A mark behind it takes Å for its base.
        $angstrom = [0xC5 => 30, 0x301 => 9];

        self::assertSame([[0xC5, [0x212B]]], Font::characters($angstrom, "\u{212B}"));
        self::assertSame([[0xC5, [0x212B]], [0x301, [0x301]]], Font::characters($angstrom, "\u{212B}\u{0301}"));
        self::assertSame([[0x1FA, [0x212B, 0x301]]], Font::characters($angstrom + [0x1FA => 31], "\u{212B}\u{0301}"));
    }

    public function testACharacterThatIsNeverComposedAgainStaysInItsParts(): void
    {
        // The Indic letter qa is made of ka and the nukta; Normalization Form C never composes it again.
        $glyphIds = [0x958 => 50, 0x915 => 51, 0x93C => 52, 0x301 => 9];

        self::assertSame([[0x958, [0x958]]], Font::characters($glyphIds, "\u{0958}"));
        self::assertSame([[0x915, [0x958]], [0x93C, []], [0x301, [0x301]]], Font::characters($glyphIds, "\u{0958}\u{0301}"));
    }

    public function testASyllableOfHangulWrittenAsJamoBecomesOneCharacter(): void
    {
        // A leading jamo and a vowel jamo form a syllable, which takes a trailing jamo.
        $glyphIds = [0x1100 => 40, 0x1161 => 41, 0x11A8 => 42, 0xAC00 => 43, 0xAC01 => 44];

        self::assertSame([[0xAC00, [0x1100, 0x1161]]], Font::characters($glyphIds, "\u{1100}\u{1161}"));
        self::assertSame([[0xAC01, [0x1100, 0x1161, 0x11A8]]], Font::characters($glyphIds, "\u{1100}\u{1161}\u{11A8}"));

        // A font never shows a syllable next to the jamo it is made of: when it lacks the syllable of all three,
        // the leading and the vowel jamo stay apart as well, although it has their syllable.
        $withoutTrailing = [0x1100 => 40, 0x1161 => 41, 0x11A8 => 42, 0xAC00 => 43];
        $jamoOnly = [0x1100 => 40, 0x1161 => 41];

        self::assertSame([[0x1100, [0x1100]], [0x1161, [0x1161]], [0x11A8, [0x11A8]]], Font::characters($withoutTrailing, "\u{1100}\u{1161}\u{11A8}"));
        self::assertSame([[0x1100, [0x1100]], [0x1161, [0x1161]]], Font::characters($jamoOnly, "\u{1100}\u{1161}"));
    }

    public function testAPrecomposedSyllableOfHangulTakesATrailingJamoBehindIt(): void
    {
        // The syllable 가 takes the trailing jamo behind it when the font has 각.
        $glyphIds = [0x1100 => 40, 0x1161 => 41, 0x11A8 => 42, 0xAC00 => 43];

        self::assertSame([[0xAC01, [0xAC00, 0x11A8]]], Font::characters($glyphIds + [0xAC01 => 44], "\u{AC00}\u{11A8}"));

        // Without 각, 가 falls back to its jamo, which the trailing jamo follows, and a mark behind the jamo
        // belongs to it.
        $jamo = [[0x1100, [0xAC00]], [0x1161, []], [0x11A8, [0x11A8]]];

        self::assertSame($jamo, Font::characters($glyphIds, "\u{AC00}\u{11A8}"));
        self::assertSame([...$jamo, [0x301, [0x301]]], Font::characters($glyphIds + [0x301 => 9], "\u{AC00}\u{11A8}\u{0301}"));

        // A syllable that the font lacks shows its jamo when the font has them, and the shorter one it has
        // when it lacks one of them.
        self::assertSame([[0x1100, [0xAC01]], [0x1161, []], [0x11A8, []]], Font::characters($glyphIds, "\u{AC01}"));
        self::assertSame([[0xAC00, [0xAC01]], [0x11A8, []]], Font::characters([0x1100 => 40, 0x11A8 => 42, 0xAC00 => 43], "\u{AC01}"));
    }

    public function testTheJamoOfTheOldHangulFormNoPrecomposedSyllable(): void
    {
        // A trailing jamo of the old Hangul forms no precomposed syllable, so the leading and the vowel jamo
        // before it stay apart although the font has their syllable, and a precomposed syllable before it
        // falls back to its jamo.
        $glyphIds = [0x1100 => 40, 0x1161 => 41, 0xD7CB => 45, 0xAC00 => 43];
        $jamo = [[0x1100, [0x1100]], [0x1161, [0x1161]], [0xD7CB, [0xD7CB]]];

        self::assertSame($jamo, Font::characters($glyphIds, "\u{1100}\u{1161}\u{D7CB}"));
        self::assertSame([[0x1100, [0xAC00]], [0x1161, []], [0xD7CB, [0xD7CB]]], Font::characters($glyphIds, "\u{AC00}\u{D7CB}"));

        // An extended leading jamo forms no precomposed syllable either.
        self::assertSame([[0xA960, [0xA960]], [0x1161, [0x1161]]], Font::characters($glyphIds + [0xA960 => 46], "\u{A960}\u{1161}"));
    }

    public function testASyllableOfHangulThatAMarkFollowsTakesItsShortestForm(): void
    {
        // The font has the jamo of 각, but a syllable that a mark follows is not taken down to them.
        $glyphIds = [0x1100 => 40, 0x1161 => 41, 0x11A8 => 42, 0xAC00 => 43, 0xAC01 => 44, 0x301 => 9];

        self::assertSame([[0xAC01, [0xAC01]], [0x301, [0x301]]], Font::characters($glyphIds, "\u{AC01}\u{0301}"));
        self::assertSame([[0xAC00, [0x1100, 0x1161]], [0x301, [0x301]]], Font::characters($glyphIds, "\u{1100}\u{1161}\u{0301}"));

        // One the font lacks shows its jamo, as it would without the mark, and the mark follows the last jamo.
        unset($glyphIds[0xAC01]);

        $jamo = [[0x1100, [0xAC01]], [0x1161, []], [0x11A8, []]];

        self::assertSame([...$jamo, [0x301, [0x301]]], Font::characters($glyphIds, "\u{AC01}\u{0301}"));

        // Without all of the jamo, it shows the shorter syllable it has.
        $partial = [0x11A8 => 42, 0xAC00 => 43, 0x301 => 9];

        self::assertSame([[0xAC00, [0xAC01]], [0x11A8, []], [0x301, [0x301]]], Font::characters($partial, "\u{AC01}\u{0301}"));
    }

    public function testTheFillersOfHangulFormNoSyllable(): void
    {
        // A filler takes the place of a jamo that is missing, so it forms no syllable with the jamo behind it. A
        // font shows it although it is default ignorable by the Unicode standard.
        $glyphIds = [0x115F => 40, 0x1160 => 41, 0x1161 => 42, 0xAC00 => 43];

        self::assertSame([[0x115F, [0x115F]], [0x1160, [0x1160]]], Font::characters($glyphIds, "\u{115F}\u{1160}"));
        self::assertSame([[0x115F, [0x115F]], [0x1161, [0x1161]]], Font::characters($glyphIds, "\u{115F}\u{1161}"));
    }

    public function testACharacterThatIsDefaultIgnorableShowsNoGlyph(): void
    {
        // A soft hyphen, a zero-width space, a word joiner and a byte order mark show no glyph, whether the
        // font has them or not.
        $glyphIds = self::ACCENTS + [0xAD => 12, 0x200B => 13, 0x2060 => 14, 0xFEFF => 15];

        self::assertSame([[0x41, [0x41]], [0x42, [0x42]]], Font::characters($glyphIds, "A\u{00AD}\u{200B}\u{2060}B"));
        self::assertSame([[0x41, [0x41]], [0x42, [0x42]]], Font::characters(self::ACCENTS, "A\u{00AD}\u{FEFF}B"));
        self::assertSame([], Font::characters($glyphIds, "\u{200D}\u{00AD}"));
    }

    public function testACombiningGraphemeJoinerShowsNoGlyphButKeepsAMarkFromJoining(): void
    {
        // The joiner between e and the acute shows no glyph; the acute does not join e all the same.
        self::assertSame([[0x65, [0x65]], [0x301, [0x301]], [0x41, [0x41]]], Font::characters(self::ACCENTS, "e\u{034F}\u{0301}A"));
    }

    public function testADecomposedTextIsShapedAsItsComposedCharacter(): void
    {
        // A kerning pair of é and B applies to a text that comes as e and an acute accent.
        $subtable = Layout::pairPosition(Layout::coverage([21]), 0x0004, 0x0000, [[[2, [-60], []]]]);
        $lookup = ['type' => 2, 'subtables' => [$subtable]];
        $tables = ['GPOS' => Font::positioning(['kern' => ['pair' => $lookup]])];

        self::assertSame([[21, -60.0, 0.0, [0x65, 0x301]], [2, 0.0, 0.0, [0x42]]], Font::shape($tables, "e\u{0301}B", self::ACCENTS));
    }

    public function testThePartsOfADecomposedCharacterCarryItsCodePoints(): void
    {
        // é in a font without it shows e and the accent; the e stands for é.
        $glyphIds = [0x41 => 1, 0x65 => 20, 0x301 => 9];

        self::assertSame([[20, 0.0, 0.0, [0xE9]], [9, 0.0, 0.0, []], [1, 0.0, 0.0, [0x41]]], Font::shape([], 'éA', $glyphIds));
    }
}
