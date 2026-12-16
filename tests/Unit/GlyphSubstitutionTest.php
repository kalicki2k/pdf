<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Tests\Support\OpenTypeLayoutFixture as Layout;
use Kalle\Pdf\Tests\Support\TestFont as Font;
use PHPUnit\Framework\TestCase;

use function pack;
use function strlen;

final class GlyphSubstitutionTest extends TestCase
{
    protected function tearDown(): void
    {
        Font::removeWrittenFiles();
    }

    public function testASingleSubstitutionMovesCoveredGlyphsByADelta(): void
    {
        $table = Font::substitution(['calt' => ['other' => self::move([Font::A], 14)]]);

        self::assertSame([[Font::ANOTHER_A, [0x41]], [Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'AB'));
        self::assertSame([[Font::ANOTHER_A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A'));

        $table = Font::substitution(['calt' => ['letter' => self::move([Font::V, Font::W], -9)]]);

        self::assertSame([[Font::A, [0x56]], [Font::B, [0x57]]], Font::glyphs(['GSUB' => $table], 'VW'));
    }

    public function testASingleSubstitutionPicksTheSubstituteByCoverageIndex(): void
    {
        // A is the first covered glyph and C the second, although B lies between them.
        $table = Font::substitution(['calt' => ['other' => self::single([Font::A, Font::C], [Font::D, Font::B])]]);

        self::assertSame([[Font::D, [0x41]], [Font::B, [0x42]], [Font::B, [0x43]]], Font::glyphs(['GSUB' => $table], 'ABC'));
    }

    public function testASubstituteBeyondTheLastGlyphOfTheFontIsNotUsed(): void
    {
        $table = Font::substitution(['calt' => ['missing' => self::single([Font::B], [99])]]);

        self::assertSame([[Font::A, [0x41]], [Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'AB'));
    }

    public function testAMultipleSubstitutionReplacesAGlyphByASequence(): void
    {
        $lookup = ['type' => 2, 'subtables' => [Layout::multiple(Layout::coverage([Font::A]), [[Font::D, Font::B]])]];
        $table = Font::substitution(['ccmp' => ['split' => $lookup]]);

        // The first glyph of the sequence stands for the character.
        self::assertSame(
            [[Font::D, [0x41]], [Font::B, []], [Font::B, [0x42]]],
            Font::glyphs(['GSUB' => $table], 'AB')
        );
    }

    public function testAnAlternateSubstitutionTakesTheFirstAlternate(): void
    {
        $lookup = ['type' => 3, 'subtables' => [Layout::alternate(Layout::coverage([Font::C]), [[Font::D, Font::B]])]];
        $table = Font::substitution(['calt' => ['choice' => $lookup]]);

        self::assertSame([[Font::D, [0x43]]], Font::glyphs(['GSUB' => $table], 'C'));
    }

    public function testALigatureReplacesItsComponentsAndStandsForTheirCodePoints(): void
    {
        $table = Font::substitution(['liga' => ['ligatures' => Font::ligatures()]]);

        self::assertSame([[Font::FI, [0x66, 0x69]]], Font::glyphs(['GSUB' => $table], 'fi'));
        self::assertSame([[Font::FF, [0x66, 0x66]]], Font::glyphs(['GSUB' => $table], 'ff'));
        self::assertSame([[Font::FFI, [0x66, 0x66, 0x69]]], Font::glyphs(['GSUB' => $table], 'ffi'));
        self::assertSame([[Font::FF, [0x66, 0x66]], [Font::L, [0x6C]]], Font::glyphs(['GSUB' => $table], 'ffl'));
        self::assertSame([[Font::FI, [0x66, 0x69]], [Font::I, [0x69]]], Font::glyphs(['GSUB' => $table], 'fii'));
        self::assertSame([[Font::FI, [0x66, 0x69]], [Font::F, [0x66]]], Font::glyphs(['GSUB' => $table], 'fif'));
    }

    public function testTheFirstLigatureOfASetThatMatchesWins(): void
    {
        $table = Font::substitution(['liga' => ['ligatures' => ['type' => 4, 'subtables' => [Layout::ligatures(
            Layout::coverage([Font::F]),
            [[[Font::FF, [Font::F]], [Font::FFI, [Font::F, Font::I]]]]
        )]]]]);

        self::assertSame([[Font::FF, [0x66, 0x66]], [Font::I, [0x69]]], Font::glyphs(['GSUB' => $table], 'ffi'));
    }

    public function testALigatureDoesNotFormAcrossAMark(): void
    {
        $table = Font::substitution(['liga' => ['ligatures' => Font::ligatures()]]);

        $text = 'f' . Font::MARK . 'i';

        self::assertSame([[Font::F, [0x66]], [Font::ACCENT, [0x301]], [Font::I, [0x69]]], Font::glyphs(['GSUB' => $table], $text));
    }

    public function testALigatureFormsAcrossMarksWhenItsLookupIgnoresThem(): void
    {
        // Without glyph classes, the accent is known as a mark by its character.
        $table = Font::substitution(['liga' => ['across' => ['type' => 4, 'flag' => 0x0008, 'subtables' => [
            Layout::ligatures(Layout::coverage([Font::F]), [[[Font::FI, [Font::I]]]]),
        ]]]]);

        $text = 'f' . Font::MARK . 'i';

        // The mark stays behind the ligature.
        self::assertSame([[Font::FI, [0x66, 0x69]], [Font::ACCENT, [0x301]]], Font::glyphs(['GSUB' => $table], $text));
    }

    public function testAReverseChainedSubstitutionNeedsTheGlyphsBeforeAndAfter(): void
    {
        $table = Font::substitution(['calt' => ['reverse' => ['type' => 8, 'subtables' => [
            Layout::reverseChain(Layout::coverage([Font::B]), [Layout::coverage([Font::A])], [Layout::coverage([Font::C])], [Font::C]),
        ]]]]);

        self::assertSame([[Font::A, [0x41]], [Font::C, [0x42]], [Font::C, [0x43]]], Font::glyphs(['GSUB' => $table], 'ABC'));
        self::assertSame([[Font::A, [0x41]], [Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'AB'));
        self::assertSame([[Font::C, [0x43]], [Font::B, [0x42]], [Font::C, [0x43]]], Font::glyphs(['GSUB' => $table], 'CBC'));
        self::assertSame(
            [[Font::A, [0x41]], [Font::B, [0x42]], [Font::B, [0x42]], [Font::C, [0x43]]],
            Font::glyphs(['GSUB' => $table], 'ABBC')
        );
    }

    public function testAnExtensionSubtableHoldsAnotherSubtable(): void
    {
        $table = Font::substitution(['calt' => ['extended' => ['type' => 7, 'subtables' => [
            Layout::extension(1, Layout::singleByCoverageIndex(Layout::coverage([Font::L]), [Font::F])),
        ]]]]);

        self::assertSame([[Font::F, [0x6C]], [Font::F, [0x6C]]], Font::glyphs(['GSUB' => $table], 'll'));
        self::assertSame([[Font::A, [0x41]], [Font::F, [0x6C]]], Font::glyphs(['GSUB' => $table], 'Al'));
    }

    public function testALookupOfATypeNoShapingAppliesChangesNothing(): void
    {
        $table = Font::substitution(['calt' => ['unknown' => ['type' => 9, 'subtables' => [Layout::singleByDelta(Layout::coverage([Font::A]), 14)]]]]);

        self::assertSame([[Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], 'A'));
    }

    public function testASimpleContextAppliesTheLookupsOfItsRecords(): void
    {
        // Lookup 0 is the rule, which the feature names; lookup 1 turns B into D.
        $table = Font::substitution(
            ['calt' => ['rule' => ['type' => 5, 'subtables' => [Layout::contextual(false, 1, Layout::coverage([Font::A]), [
                Layout::rule([], [Font::A, Font::B], [], [[1, 1]]),
            ])]]]],
            null,
            ['toD' => self::single([Font::B], [Font::D])]
        );

        self::assertSame([[Font::A, [0x41]], [Font::D, [0x42]]], Font::glyphs(['GSUB' => $table], 'AB'));
        self::assertSame([[Font::B, [0x42]], [Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], 'BA'));
        self::assertSame([[Font::A, [0x41]], [Font::D, [0x42]], [Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'ABB'));
        // The A before does not match; the one behind it does.
        self::assertSame([[Font::A, [0x41]], [Font::A, [0x41]], [Font::D, [0x42]]], Font::glyphs(['GSUB' => $table], 'AAB'));
    }

    public function testAContextMatchesGlyphClasses(): void
    {
        // A and C are of class 1, B and D of class 2: A or C followed by B or D.
        $table = Font::substitution(
            ['calt' => ['rule' => ['type' => 5, 'subtables' => [Layout::contextual(false, 2, Layout::coverage([Font::A, Font::C]), [
                Layout::rule([], [1, 2], [], [[1, 1]]),
            ], ['input' => Font::classes()])]]]],
            null,
            ['toD' => self::single([Font::B, Font::D], [Font::D, Font::B])]
        );

        self::assertSame([[Font::A, [0x41]], [Font::D, [0x42]]], Font::glyphs(['GSUB' => $table], 'AB'));
        self::assertSame([[Font::C, [0x43]], [Font::B, [0x44]]], Font::glyphs(['GSUB' => $table], 'CD'));
        self::assertSame([[Font::A, [0x41]], [Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], 'AA'));
        self::assertSame([[Font::D, [0x44]], [Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'DB'));
    }

    public function testAContextMatchesCoverageTables(): void
    {
        // Lookup 0 is the rule; lookup 1 turns A into C.
        $table = Font::substitution(
            ['calt' => ['rule' => ['type' => 5, 'subtables' => [Layout::contextual(false, 3, null, [
                Layout::rule([], [Layout::coverage([Font::D]), Layout::coverage([Font::A])], [], [[1, 1]]),
            ])]]]],
            null,
            ['toC' => self::single([Font::A], [Font::C])]
        );

        self::assertSame([[Font::D, [0x44]], [Font::C, [0x41]]], Font::glyphs(['GSUB' => $table], 'DA'));
        self::assertSame([[Font::A, [0x41]], [Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], 'AA'));
    }

    public function testASimpleContextOfTheThirdFormatIsLaidOutAsTheSpecificationStates(): void
    {
        // The same rule as above, with its subtable written by hand as the specification lays it out and not by the
        // builder of the fixtures: the format, the count of the glyphs, the count of the records, the coverage offsets
        // of the glyphs, the record, then the coverage tables. Lookup 0 is the rule; lookup 1 turns A into C.
        $behind = Layout::coverage([Font::D]);
        $next = Layout::coverage([Font::A]);
        $start = 14;
        $subtable = pack('n3', 3, 2, 1) . pack('n2', $start, $start + strlen($behind)) . pack('n2', 1, 1) . $behind . $next;
        $table = Font::substitution(
            ['calt' => ['rule' => ['type' => 5, 'subtables' => [$subtable]]]],
            null,
            ['toC' => self::single([Font::A], [Font::C])]
        );

        self::assertSame([[Font::D, [0x44]], [Font::C, [0x41]]], Font::glyphs(['GSUB' => $table], 'DA'));
        self::assertSame([[Font::A, [0x41]], [Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], 'AA'));
    }

    public function testAChainedContextNeedsTheGlyphsBeforeAndAfter(): void
    {
        // Lookup 0 is the rule: C before, B A in the input, D after; lookup 1 turns A into C.
        $table = Font::substitution(
            ['clig' => ['rule' => ['type' => 6, 'subtables' => [Layout::contextual(true, 1, Layout::coverage([Font::B]), [
                Layout::rule([Font::C], [Font::B, Font::A], [Font::D], [[1, 1]]),
            ])]]]],
            null,
            ['toC' => self::single([Font::A], [Font::C])]
        );

        self::assertSame([[Font::C, [0x43]], [Font::B, [0x42]], [Font::C, [0x41]], [Font::D, [0x44]]], Font::glyphs(['GSUB' => $table], 'CBAD'));
        self::assertSame([[Font::C, [0x43]], [Font::B, [0x42]], [Font::A, [0x41]], [Font::C, [0x43]]], Font::glyphs(['GSUB' => $table], 'CBAC'));
        self::assertSame([[Font::B, [0x42]], [Font::A, [0x41]], [Font::D, [0x44]]], Font::glyphs(['GSUB' => $table], 'BAD'));
        self::assertSame([[Font::C, [0x43]], [Font::B, [0x42]], [Font::A, [0x41]], [Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'CBAB'));
    }

    public function testAChainedContextMatchesGlyphClasses(): void
    {
        // Lookup 0 is the rule: B or D before, A or C A or C in the input, B or D after; lookups 1 and 2
        // turn A into C and into D.
        $classes = Font::classes();
        $table = Font::substitution(
            ['clig' => ['rule' => ['type' => 6, 'subtables' => [Layout::contextual(true, 2, Layout::coverage([Font::A, Font::C]), [
                Layout::rule([2], [1, 1], [2], [[0, 1], [1, 2]]),
            ], ['backtrack' => $classes, 'input' => $classes, 'lookahead' => $classes])]]]],
            null,
            ['toC' => self::single([Font::A], [Font::C]), 'toD' => self::single([Font::A], [Font::D])]
        );

        self::assertSame([[Font::B, [0x42]], [Font::C, [0x41]], [Font::D, [0x41]], [Font::D, [0x44]]], Font::glyphs(['GSUB' => $table], 'BAAD'));
        self::assertSame([[Font::D, [0x44]], [Font::C, [0x41]], [Font::D, [0x41]], [Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'DAAB'));
        self::assertSame([[Font::B, [0x42]], [Font::A, [0x41]], [Font::A, [0x41]], [Font::C, [0x43]]], Font::glyphs(['GSUB' => $table], 'BAAC'));
    }

    public function testAChainedContextMatchesCoverageTables(): void
    {
        // Lookup 0 is the rule: A before, W in the input, f after; lookup 1 moves V and W down by 9.
        $table = Font::substitution(
            ['clig' => ['rule' => ['type' => 6, 'subtables' => [Layout::contextual(true, 3, null, [
                Layout::rule([Layout::coverage([Font::A])], [Layout::coverage([Font::W])], [Layout::coverage([Font::F])], [[0, 1]]),
            ])]]]],
            null,
            ['down' => self::move([Font::V, Font::W], -9)]
        );

        self::assertSame([[Font::A, [0x41]], [Font::B, [0x57]], [Font::F, [0x66]]], Font::glyphs(['GSUB' => $table], 'AWf'));
        self::assertSame([[Font::A, [0x41]], [Font::W, [0x57]], [Font::I, [0x69]]], Font::glyphs(['GSUB' => $table], 'AWi'));
        self::assertSame([[Font::B, [0x42]], [Font::W, [0x57]], [Font::F, [0x66]]], Font::glyphs(['GSUB' => $table], 'BWf'));
    }

    public function testAMatchedContextConsumesItsInputEvenWhenItsRecordsChangeNothing(): void
    {
        // Lookup 0 holds the rules, lookup 1 moves V and W down and lookup 2 turns B into D. On AB the
        // record does nothing to A, on BA it turns B into D.
        $table = Font::substitution(
            ['calt' => ['rules' => ['type' => 5, 'subtables' => [Layout::contextual(false, 1, Layout::coverage([Font::A, Font::B]), [
                Layout::rule([], [Font::A, Font::B], [], [[0, 1]]),
                Layout::rule([], [Font::B, Font::A], [], [[0, 2]]),
            ])]]]],
            null,
            ['down' => self::move([Font::V, Font::W], -9), 'toD' => self::single([Font::B], [Font::D])]
        );

        // The A B that matched is behind the lookup, so the B of it does not start a match on the A after it.
        self::assertSame([[Font::A, [0x41]], [Font::B, [0x42]], [Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], 'ABA'));
        self::assertSame([[Font::D, [0x42]], [Font::A, [0x41]], [Font::A, [0x41]]], Font::glyphs(['GSUB' => $table], 'BAA'));
        // The B behind the matched A B starts a match of its own.
        self::assertSame(
            [[Font::A, [0x41]], [Font::B, [0x42]], [Font::D, [0x42]], [Font::A, [0x41]]],
            Font::glyphs(['GSUB' => $table], 'ABBA')
        );
    }

    public function testARecordBehindALigatureNamesTheGlyphThatMovedUp(): void
    {
        // Lookup 0 holds the rules, lookup 1 joins f and i, lookup 2 turns A into C and lookup 3 C into D.
        // The first rule names the A behind the ligature before and after the ligature forms.
        $table = Font::substitution(
            ['clig' => ['rules' => ['type' => 5, 'subtables' => [Layout::contextual(false, 1, Layout::coverage([Font::F]), [
                Layout::rule([], [Font::F, Font::F, Font::I, Font::A], [], [[3, 2], [1, 1]]),
                Layout::rule([], [Font::F, Font::F, Font::I, Font::C], [], [[1, 1], [3, 3]]),
            ])]]]],
            null,
            ['join' => ['type' => 4, 'subtables' => [Layout::ligatures(Layout::coverage([Font::F]), [[[Font::FI, [Font::I]]]])]],
            'toC' => self::single([Font::A], [Font::C]),
            'toD' => self::single([Font::C], [Font::D])]
        );

        self::assertSame(
            [[Font::F, [0x66]], [Font::FI, [0x66, 0x69]], [Font::C, [0x41]]],
            Font::glyphs(['GSUB' => $table], 'ffiA')
        );

        // Behind the ligature, the record of the third glyph has nothing left to name: C stays as it is.
        self::assertSame(
            [[Font::F, [0x66]], [Font::FI, [0x66, 0x69]], [Font::C, [0x43]]],
            Font::glyphs(['GSUB' => $table], 'ffiC')
        );
    }

    public function testRecordsBehindAMultipleSubstitutionNameTheNewGlyphs(): void
    {
        // Lookup 0 holds the rule, lookup 1 splits A into D and B, lookup 2 turns B into D and lookup 3
        // A into C. The second part of the split is what the second record names.
        $table = Font::substitution(
            ['calt' => ['rule' => ['type' => 5, 'subtables' => [Layout::contextual(false, 1, Layout::coverage([Font::A]), [
                Layout::rule([], [Font::A, Font::B, Font::A], [], [[0, 1], [1, 2], [3, 3]]),
            ])]]]],
            null,
            ['split' => ['type' => 2, 'subtables' => [Layout::multiple(Layout::coverage([Font::A]), [[Font::D, Font::B]])]],
            'toD' => self::single([Font::B], [Font::D]),
            'toC' => self::single([Font::A], [Font::C])]
        );

        self::assertSame(
            [[Font::D, [0x41]], [Font::D, []], [Font::B, [0x42]], [Font::C, [0x41]]],
            Font::glyphs(['GSUB' => $table], 'ABA')
        );
        self::assertSame(
            [[Font::A, [0x41]], [Font::A, [0x41]], [Font::B, [0x42]]],
            Font::glyphs(['GSUB' => $table], 'AAB')
        );
    }

    public function testARuleMatchesAcrossTheGlyphsItsLookupIgnores(): void
    {
        // Lookup 0 is the rule; lookup 1 turns B into D.
        $rule = ['type' => 6, 'subtables' => [Layout::contextual(true, 3, null, [
            Layout::rule([], [Layout::coverage([Font::B])], [Layout::coverage([Font::C])], [[0, 1]]),
        ])]];
        $toD = ['toD' => self::single([Font::B], [Font::D])];

        $ignoringMarks = Font::substitution(['clig' => ['rule' => ['flag' => 0x0008] + $rule]], null, $toD);

        self::assertSame(
            [[Font::D, [0x42]], [Font::ACCENT, [0x301]], [Font::C, [0x43]]],
            Font::glyphs(['GSUB' => $ignoringMarks], 'B' . Font::MARK . 'C')
        );
        self::assertSame(
            [[Font::D, [0x42]], [Font::ACCENT, [0x301]], [Font::ACCENT, [0x301]], [Font::C, [0x43]]],
            Font::glyphs(['GSUB' => $ignoringMarks], 'B' . Font::MARK . Font::MARK . 'C')
        );

        $takingMarks = Font::substitution(['clig' => ['rule' => $rule]], null, $toD);

        self::assertSame(
            [[Font::B, [0x42]], [Font::ACCENT, [0x301]], [Font::C, [0x43]]],
            Font::glyphs(['GSUB' => $takingMarks], 'B' . Font::MARK . 'C')
        );
    }

    public function testANestedLookupMatchesWithItsOwnFlags(): void
    {
        // Lookup 0 matches B, the accent and C without ignoring anything. Lookup 1 joins B and C over the
        // accent, which it ignores; lookup 2 changes the accent into another one, which it ignores too, but
        // a lookup that another one applies to a glyph acts on it whether it ignores it or not. Lookup 3
        // would turn C into D, but C is gone when its record comes.
        $table = Font::substitution(
            ['clig' => ['rule' => ['type' => 5, 'subtables' => [Layout::contextual(false, 3, null, [
                Layout::rule(
                    [],
                    [Layout::coverage([Font::B]), Layout::coverage([Font::ACCENT]), Layout::coverage([Font::C])],
                    [],
                    [[0, 1], [1, 2], [2, 3]]
                ),
            ])]]]],
            null,
            [
                'join' => ['type' => 4, 'flag' => 0x0008, 'subtables' => [Layout::ligatures(
                    Layout::coverage([Font::B]),
                    [[[Font::ANOTHER_B, [Font::C]]]]
                )]],
                'accent' => ['type' => 1, 'flag' => 0x0008, 'subtables' => [Layout::singleByDelta(Layout::coverage([Font::ACCENT]), 8)]],
                'toD' => self::single([Font::C], [Font::D]),
            ]
        );

        self::assertSame(
            [[Font::ANOTHER_B, [0x42, 0x43]], [Font::ANOTHER_ACCENT, [0x301]]],
            Font::glyphs(['GSUB' => $table], 'B' . Font::MARK . 'C')
        );
    }

    public function testARecordThatNamesALookupTheFontDoesNotHaveIsSkipped(): void
    {
        // Lookup 0 is the rule; lookup 1 turns B into D. Its first record names lookup 7, which does not exist.
        $rule = Layout::rule([], [Font::A, Font::B], [], [[1, 7], [1, 1]]);
        $toD = ['toD' => self::single([Font::B], [Font::D])];

        $table = Font::substitution(['calt' => ['rule' => ['type' => 5, 'subtables' => [Layout::contextual(false, 1, Layout::coverage([Font::A]), [$rule])]]]], null, $toD);

        self::assertSame([[Font::A, [0x41]], [Font::D, [0x42]]], Font::glyphs(['GSUB' => $table], 'AB'));

        $table = Font::substitution(
            ['calt' => ['rule' => ['type' => 5, 'subtables' => [Layout::contextual(false, 1, Layout::coverage([Font::A]), [Layout::rule([], [Font::A, Font::B], [], [[1, 7]])])]]]],
            null,
            $toD
        );

        self::assertSame([[Font::A, [0x41]], [Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'AB'));
    }

    public function testABrokenLookupThatARuleNamesIsDroppedAndTheRuleStays(): void
    {
        // Lookup 1 has a coverage table that lies beyond the font's data.
        $broken = ['type' => 1, 'subtables' => ["\x00\x02\xFF\xFF\x00\x00"]];
        $rule = ['type' => 5, 'subtables' => [Layout::contextual(false, 1, Layout::coverage([Font::A]), [
            Layout::rule([], [Font::A, Font::B], [], [[0, 1], [1, 2]]),
        ])]];

        $table = Font::substitution(['calt' => ['rule' => $rule]], null, ['broken' => $broken, 'toD' => self::single([Font::B], [Font::D])]);

        self::assertSame([[Font::A, [0x41]], [Font::D, [0x42]]], Font::glyphs(['GSUB' => $table], 'AB'));

        $rule['subtables'] = [Layout::contextual(false, 1, Layout::coverage([Font::A]), [Layout::rule([], [Font::A, Font::B], [], [[1, 1]])])];
        $table = Font::substitution(['calt' => ['rule' => $rule]], null, ['broken' => $broken]);

        self::assertSame([[Font::A, [0x41]], [Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'AB'));
    }

    public function testABrokenLookupIsDroppedAndTheOthersStillWork(): void
    {
        // The ligature lookup has a coverage table that lies beyond the font's data.
        $broken = ['type' => 4, 'subtables' => ["\x00\x01\xFF\xFF\x00\x01\x00\x00"]];
        $table = Font::substitution(['liga' => ['ligatures' => $broken], 'calt' => ['toC' => self::single([Font::A], [Font::C])]]);

        self::assertSame([[Font::C, [0x41]], [Font::F, [0x66]], [Font::I, [0x69]]], Font::glyphs(['GSUB' => $table], 'Afi'));
        self::assertSame([[Font::C, [0x41]], [Font::C, [0x41]]], Font::glyphs(['GSUB' => $table], 'AA'));
    }

    public function testALayoutTableOfAnotherVersionIsIgnored(): void
    {
        $table = "\x00\x02\x00\x00" . substr(Font::substitution(['liga' => ['ligatures' => Font::ligatures()]]), 4);

        self::assertSame([[Font::F, [0x66]], [Font::I, [0x69]]], Font::glyphs(['GSUB' => $table], 'fi'));
    }

    public function testLookupsAreAppliedInTheOrderOfTheLookupList(): void
    {
        // The feature list names the lookup that turns A into B last, but the lookup list has it first,
        // so A becomes B and then D. In the order of the features, A would stay B.
        $table = Font::substitution([
            'liga' => ['aToB' => self::single([Font::A], [Font::B])],
            'calt' => ['bToD' => self::single([Font::B], [Font::D])],
        ]);

        self::assertSame([[Font::D, [0x41]]], Font::glyphs(['GSUB' => $table], 'A'));
    }

    public function testALookupThatTwoFeaturesNameIsAppliedOnce(): void
    {
        $up = self::move([Font::A], 1);
        $table = Font::substitution(['calt' => ['up' => $up], 'liga' => ['up' => $up]]);

        self::assertSame([[Font::B, [0x41]]], Font::glyphs(['GSUB' => $table], 'A'));
    }

    public function testTheLookupsOfTheRequiredFeatureAreApplied(): void
    {
        $table = Font::substitution(['ss01' => ['toD' => self::single([Font::B], [Font::D])]], 'ss01');

        self::assertSame([[Font::D, [0x42]]], Font::glyphs(['GSUB' => $table], 'B'));

        $table = Font::substitution(['ss01' => ['toD' => self::single([Font::B], [Font::D])]]);

        self::assertSame([[Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'B'));
    }

    public function testFeaturesThatTextLayoutDoesNotApplyByDefaultAreLeftOut(): void
    {
        // Stylistic alternates and stylistic sets are a choice of the text.
        $table = Font::substitution([
            'salt' => ['stylish' => self::single([Font::A], [Font::ANOTHER_A])],
            'ss01' => ['set' => self::single([Font::B], [Font::D])],
            'liga' => ['ligatures' => Font::ligatures()],
        ]);

        self::assertSame([[Font::A, [0x41]], [Font::FI, [0x66, 0x69]], [Font::B, [0x42]]], Font::glyphs(['GSUB' => $table], 'AfiB'));
    }

    public function testLookupsThatApplyEachOtherTerminate(): void
    {
        // The rule applies its own lookup to the A behind it.
        $table = Font::substitution(['calt' => ['rule' => ['type' => 5, 'subtables' => [Layout::contextual(false, 1, Layout::coverage([Font::A]), [
            Layout::rule([], [Font::A, Font::A], [], [[1, 0]]),
        ])]]]]);

        self::assertSame(
            [[Font::A, [0x41]], [Font::A, [0x41]], [Font::A, [0x41]], [Font::A, [0x41]]],
            Font::glyphs(['GSUB' => $table], 'AAAA')
        );

        // Two rules apply each other.
        $table = Font::substitution(
            ['calt' => ['ab' => ['type' => 5, 'subtables' => [Layout::contextual(false, 1, Layout::coverage([Font::A]), [
                Layout::rule([], [Font::A, Font::B], [], [[1, 1]]),
            ])]]]],
            null,
            ['ba' => ['type' => 5, 'subtables' => [Layout::contextual(false, 1, Layout::coverage([Font::B]), [
                Layout::rule([], [Font::B, Font::A], [], [[1, 0]]),
            ])]]]
        );

        self::assertSame(
            [[Font::A, [0x41]], [Font::B, [0x42]], [Font::A, [0x41]], [Font::B, [0x42]]],
            Font::glyphs(['GSUB' => $table], 'ABAB')
        );
    }

    public function testAFontWithoutLayoutTablesShowsOneGlyphPerCharacter(): void
    {
        self::assertSame([[Font::F, [0x66]], [Font::I, [0x69]]], Font::glyphs([], 'fi'));
        self::assertSame(
            [[Font::F, 0.0, 0.0, [0x66]], [Font::I, 0.0, 0.0, [0x69]]],
            Font::shape([], 'fi')
        );
    }

    /**
     * Single substitution, format 1.
     *
     * @param list<int> $covered
     *
     * @return array{type: int, subtables: list<string>, flag?: int, markFilteringSet?: int}
     */
    private static function move(array $covered, int $delta): array
    {
        return ['type' => 1, 'subtables' => [Layout::singleByDelta(Layout::coverage($covered), $delta)]];
    }

    /**
     * Single substitution, format 2: one substitute per covered glyph.
     *
     * @param list<int> $covered
     * @param list<int> $substitutes
     *
     * @return array{type: int, subtables: list<string>, flag?: int, markFilteringSet?: int}
     */
    private static function single(array $covered, array $substitutes): array
    {
        return ['type' => 1, 'subtables' => [Layout::singleByCoverageIndex(Layout::coverage($covered), $substitutes)]];
    }
}
