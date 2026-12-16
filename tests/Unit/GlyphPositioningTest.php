<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Tests\Support\OpenTypeLayoutFixture as Layout;
use Kalle\Pdf\Tests\Support\TestFont as Font;
use PHPUnit\Framework\TestCase;

use function pack;
use function strlen;

final class GlyphPositioningTest extends TestCase
{
    /** The flag of a lookup that leaves marks out. */
    private const int IGNORE_MARKS = 0x0008;

    protected function tearDown(): void
    {
        Font::removeWrittenFiles();
    }

    public function testASingleAdjustmentMovesEveryCoveredGlyphAlike(): void
    {
        // An advance moves the glyphs behind; a placement shifts the glyph alone.
        $tables = ['GPOS' => Font::positioning(['kern' => ['space' => self::adjust([Font::SPACE], 0x0005, [7, -20])]])];

        self::assertSame([[Font::A, 0.0, 0.0], [Font::SPACE, -20.0, 7.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'A B'));

        // A vertical placement does not move a glyph within a line.
        $tables = ['GPOS' => Font::positioning(['kern' => ['space' => self::adjust([Font::SPACE], 0x0002, [-30])]])];

        self::assertSame([[Font::A, 0.0, 0.0], [Font::SPACE, 0.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'A B'));
    }

    public function testASingleAdjustmentIsChosenByCoverageIndex(): void
    {
        // fi moves left and narrows, ff widens and ffi narrows by its placement and its advance.
        $values = [[-20, -10], [0, 30], [-5, -5]];
        $byGlyph = Layout::singlePositionByGlyph(Layout::coverage([Font::FI, Font::FF, Font::FFI]), 0x0005, $values);
        $tables = self::withLigatures(Font::positioning(['kern' => ['ligatures' => ['type' => 1, 'subtables' => [$byGlyph]]]]));

        self::assertSame([[Font::FI, -10.0, -20.0]], Font::adjustments($tables, 'fi'));
        self::assertSame([[Font::FF, 30.0, 0.0]], Font::adjustments($tables, 'ff'));
        self::assertSame([[Font::FFI, -5.0, -5.0]], Font::adjustments($tables, 'ffi'));
    }

    public function testAVerticalAdvanceIsLeftOut(): void
    {
        $tables = self::withLigatures(Font::positioning(['kern' => ['ligature' => self::adjust([Font::FI], 0x0008, [99])]]));

        self::assertSame([[Font::FI, 0.0, 0.0]], Font::adjustments($tables, 'fi'));
    }

    public function testAPairAdjustmentMovesBothGlyphsOfAPair(): void
    {
        $subtable = Layout::pairPosition(Layout::coverage([Font::A, Font::V, Font::W]), 0x0005, 0x0001, [
            [[Font::B, [10, -100], [20]], [Font::C, [0, -50], [0]], [Font::V, [0, -150], [0]]],
            [[Font::C, [0, -70], [0]]],
            [[Font::A, [0, 0], [-30]]],
        ]);
        $tables = ['GPOS' => Font::positioning(['kern' => ['pairs' => ['type' => 2, 'subtables' => [$subtable]]]])];

        self::assertSame([[Font::A, -100.0, 10.0], [Font::B, 0.0, 20.0]], Font::adjustments($tables, 'AB'));
        self::assertSame([[Font::A, -150.0, 0.0], [Font::V, 0.0, 0.0]], Font::adjustments($tables, 'AV'));
        self::assertSame([[Font::V, -70.0, 0.0], [Font::C, 0.0, 0.0]], Font::adjustments($tables, 'VC'));
        self::assertSame([[Font::W, 0.0, 0.0], [Font::A, 0.0, -30.0]], Font::adjustments($tables, 'WA'));

        // A pair that the table does not list stays as it is.
        self::assertSame([[Font::V, 0.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($tables, 'VA'));
    }

    public function testAPairWhoseSecondGlyphIsMovedContinuesBehindThatGlyph(): void
    {
        // Both glyphs of the pair are moved, so the lookup continues behind the second one.
        $moved = self::pairs(Font::A, 0, 0x0004, [[Font::A, [-100], [-20]]]);

        self::assertSame([[Font::A, -100.0, 0.0], [Font::A, -20.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments(self::withPair($moved), 'AAA'));

        // When only the first glyph is moved, the second one can start the next pair.
        $chained = self::pairs(Font::A, 0, 0x0000, [[Font::A, [-100], []]]);

        self::assertSame([[Font::A, -100.0, 0.0], [Font::A, -100.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments(self::withPair($chained), 'AAA'));
    }

    public function testAPairAdjustmentMovesByGlyphClasses(): void
    {
        // C is of the first class and D of the second; f and i, and l and the space, form the two
        // classes of the second glyph.
        $subtable = Layout::pairPositionByClasses(
            Layout::coverage([Font::C, Font::D]),
            0x0004,
            0x0001,
            3,
            3,
            Layout::classDefinition([3 => 1, 4 => 2]),
            Layout::rangeClassDefinition([[5, 6, 1], [7, 8, 2]]),
            [[1, 1, [-80], [5]], [2, 2, [-40], [0]], [1, 2, [-10], [0]]],
        );
        $tables = ['GPOS' => Font::positioning(['kern' => ['classes' => ['type' => 2, 'subtables' => [$subtable]]]])];

        self::assertSame([[Font::C, -80.0, 0.0], [Font::F, 0.0, 5.0]], Font::adjustments($tables, 'Cf'));
        self::assertSame([[Font::D, -40.0, 0.0], [Font::L, 0.0, 0.0]], Font::adjustments($tables, 'Dl'));
        self::assertSame([[Font::C, -10.0, 0.0], [Font::L, 0.0, 0.0]], Font::adjustments($tables, 'Cl'));

        // A pair of classes the table does not list stays as it is.
        self::assertSame([[Font::A, 0.0, 0.0], [Font::F, 0.0, 0.0]], Font::adjustments($tables, 'Af'));
    }

    public function testASimpleContextAppliesAdjustments(): void
    {
        // Lookup 1 narrows by 25. A simple rule names its input alone; what lies behind it is of no account.
        $narrow = ['narrow' => self::adjust([Font::A, Font::B, Font::C, Font::D], 0x0004, [-25])];
        $records = [[0, 1], [1, 1]];

        // Format 1: lookup 0 is the rule, A B.
        $rule = Layout::contextual(false, 1, Layout::coverage([Font::A]), [Layout::rule([], [Font::A, Font::B], [], $records)]);
        $tables = ['GPOS' => Font::positioning(['kern' => ['rule' => ['type' => 7, 'subtables' => [$rule]]]], null, $narrow)];

        self::assertSame([[Font::A, -25.0, 0.0], [Font::B, -25.0, 0.0], [Font::C, 0.0, 0.0]], Font::adjustments($tables, 'ABC'));
        self::assertSame([[Font::A, -25.0, 0.0], [Font::B, -25.0, 0.0], [Font::D, 0.0, 0.0]], Font::adjustments($tables, 'ABD'));
        self::assertSame([[Font::A, -25.0, 0.0], [Font::B, -25.0, 0.0], [Font::A, -25.0, 0.0], [Font::B, -25.0, 0.0], [Font::C, 0.0, 0.0]], Font::adjustments($tables, 'ABABC'));

        // Format 2: B of class 2 followed by a glyph of class 1.
        $rules = [Layout::rule([], [2, 1], [], $records)];
        $rule = Layout::contextual(false, 2, Layout::coverage([Font::B]), $rules, ['input' => Font::classes()]);
        $tables = ['GPOS' => Font::positioning(['kern' => ['rule' => ['type' => 7, 'subtables' => [$rule]]]], null, $narrow)];

        self::assertSame([[Font::B, -25.0, 0.0], [Font::A, -25.0, 0.0]], Font::adjustments($tables, 'BA'));
        self::assertSame([[Font::B, -25.0, 0.0], [Font::C, -25.0, 0.0]], Font::adjustments($tables, 'BC'));
        self::assertSame([[Font::B, 0.0, 0.0], [Font::D, 0.0, 0.0]], Font::adjustments($tables, 'BD'));

        // Format 3: D followed by A.
        $rule = Layout::contextual(false, 3, null, [Layout::rule([], [Layout::coverage([Font::D]), Layout::coverage([Font::A])], [], $records)]);
        $tables = ['GPOS' => Font::positioning(['kern' => ['rule' => ['type' => 7, 'subtables' => [$rule]]]], null, $narrow)];

        self::assertSame([[Font::D, -25.0, 0.0], [Font::A, -25.0, 0.0]], Font::adjustments($tables, 'DA'));

        // Format 3 again, with its subtable written by hand as the specification lays it out and not by the builder
        // of the fixtures: the format, the count of the glyphs, the count of the records, the coverage offsets of
        // the glyphs, the records, then the coverage tables.
        $behind = Layout::coverage([Font::D]);
        $next = Layout::coverage([Font::A]);
        $start = 18;
        $subtable = pack('n3', 3, 2, 2) . pack('n2', $start, $start + strlen($behind)) . pack('n2n2', 0, 1, 1, 1) . $behind . $next;
        $tables = ['GPOS' => Font::positioning(['kern' => ['rule' => ['type' => 7, 'subtables' => [$subtable]]]], null, $narrow)];

        self::assertSame([[Font::D, -25.0, 0.0], [Font::A, -25.0, 0.0]], Font::adjustments($tables, 'DA'));
        self::assertSame([[Font::D, 0.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'DB'));
    }

    public function testAChainedContextAppliesAdjustments(): void
    {
        // Lookup 1 narrows by 25.
        $narrow = ['narrow' => self::adjust([Font::A, Font::B, Font::C, Font::D], 0x0004, [-25])];

        // Format 1: lookup 0 is the rule, C before, V A in the input.
        $rule = Layout::contextual(true, 1, Layout::coverage([Font::V]), [Layout::rule([Font::C], [Font::V, Font::A], [], [[1, 1]])]);
        $tables = ['GPOS' => Font::positioning(['kern' => ['rule' => ['type' => 8, 'subtables' => [$rule]]]], null, $narrow)];

        self::assertSame([[Font::C, 0.0, 0.0], [Font::V, 0.0, 0.0], [Font::A, -25.0, 0.0]], Font::adjustments($tables, 'CVA'));
        self::assertSame([[Font::V, 0.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($tables, 'VA'));

        // Format 2: A before, W A in the input, B after.
        $rules = [Layout::rule([1], [2, 1], [3], [[1, 1]])];
        $classes = [
            'backtrack' => Layout::classDefinition([1 => 1]),
            'input' => Layout::classDefinition([11 => 2, 1 => 1]),
            'lookahead' => Layout::classDefinition([2 => 3]),
        ];
        $rule = Layout::contextual(true, 2, Layout::coverage([Font::W]), $rules, $classes);
        $tables = ['GPOS' => Font::positioning(['kern' => ['rule' => ['type' => 8, 'subtables' => [$rule]]]], null, $narrow)];

        self::assertSame([[Font::A, 0.0, 0.0], [Font::W, 0.0, 0.0], [Font::A, -25.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'AWAB'));
        self::assertSame([[Font::A, 0.0, 0.0], [Font::W, 0.0, 0.0], [Font::A, 0.0, 0.0], [Font::C, 0.0, 0.0]], Font::adjustments($tables, 'AWAC'));
        self::assertSame([[Font::B, 0.0, 0.0], [Font::W, 0.0, 0.0], [Font::A, 0.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'BWAB'));

        // Format 3: f before, i in the input, a space after; lookup 1 widens by 40.
        $rule = Layout::contextual(true, 3, null, [
            Layout::rule([Layout::coverage([Font::F])], [Layout::coverage([Font::I])], [Layout::coverage([Font::SPACE])], [[0, 1]]),
        ]);
        $wide = ['wide' => self::adjust([Font::I, Font::L, Font::V, Font::W], 0x0004, [40])];
        $tables = ['GPOS' => Font::positioning(['kern' => ['rule' => ['type' => 8, 'subtables' => [$rule]]]], null, $wide)];

        self::assertSame([[Font::F, 0.0, 0.0], [Font::I, 40.0, 0.0], [Font::SPACE, 0.0, 0.0]], Font::adjustments($tables, 'fi '));
        self::assertSame([[Font::L, 0.0, 0.0], [Font::I, 0.0, 0.0], [Font::SPACE, 0.0, 0.0]], Font::adjustments($tables, 'li '));
    }

    public function testAnExtensionSubtableHoldsAnotherSubtable(): void
    {
        $byGlyph = Layout::singlePositionByGlyph(Layout::coverage([Font::FI, Font::FF]), 0x0004, [[-10], [20]]);
        $tables = self::withLigatures(Font::positioning(['kern' => ['ligatures' => ['type' => 9, 'subtables' => [Layout::extension(1, $byGlyph)]]]]));

        self::assertSame([[Font::FI, -10.0, 0.0]], Font::adjustments($tables, 'fi'));
        self::assertSame([[Font::FF, 20.0, 0.0]], Font::adjustments($tables, 'ff'));
    }

    public function testAFlagDecidesWhichGlyphsAPairLeavesOut(): void
    {
        $ligatures = ['GSUB' => Font::substitution(['liga' => ['ligatures' => Font::ligatures()]]), 'GDEF' => Font::glyphClasses()];

        // Base glyphs are left out, so the accent pairs with the ligature behind the A.
        $pairs = [[Font::FI, [0], [-70]]];
        $text = Font::MARK . 'Afi';
        $leavingOut = $ligatures + ['GPOS' => Font::positioning(['kern' => ['pair' => self::pairs(Font::ACCENT, 0x0002, 0x0004, $pairs)]])];
        $taking = $ligatures + ['GPOS' => Font::positioning(['kern' => ['pair' => self::pairs(Font::ACCENT, 0, 0x0004, $pairs)]])];

        self::assertSame([[Font::ACCENT, 0.0, 0.0], [Font::A, 0.0, 0.0], [Font::FI, -70.0, 0.0]], Font::adjustments($leavingOut, $text));
        self::assertSame([[Font::ACCENT, 0.0, 0.0], [Font::A, 0.0, 0.0], [Font::FI, 0.0, 0.0]], Font::adjustments($taking, $text));

        // Ligatures are left out, so the accent pairs with the A behind the ligature.
        $pairs = [[Font::A, [0], [-70]]];
        $text = Font::MARK . 'fiA';
        $leavingOut = $ligatures + ['GPOS' => Font::positioning(['kern' => ['pair' => self::pairs(Font::ACCENT, 0x0004, 0x0004, $pairs)]])];
        $taking = $ligatures + ['GPOS' => Font::positioning(['kern' => ['pair' => self::pairs(Font::ACCENT, 0, 0x0004, $pairs)]])];

        self::assertSame([[Font::ACCENT, 0.0, 0.0], [Font::FI, 0.0, 0.0], [Font::A, -70.0, 0.0]], Font::adjustments($leavingOut, $text));
        self::assertSame([[Font::ACCENT, 0.0, 0.0], [Font::FI, 0.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($taking, $text));

        // Marks are left out, so D pairs with the space behind the accent.
        $pairs = [[Font::SPACE, [70], [0]]];
        $text = 'D' . Font::MARK . ' ';
        $leavingOut = ['GDEF' => Font::glyphClasses(), 'GPOS' => Font::positioning(['kern' => ['pair' => self::pairs(Font::D, self::IGNORE_MARKS, 0x0004, $pairs)]])];
        $taking = ['GDEF' => Font::glyphClasses(), 'GPOS' => Font::positioning(['kern' => ['pair' => self::pairs(Font::D, 0, 0x0004, $pairs)]])];

        self::assertSame([[Font::D, 70.0, 0.0], [Font::ACCENT, 0.0, 0.0], [Font::SPACE, 0.0, 0.0]], Font::adjustments($leavingOut, $text));
        self::assertSame([[Font::D, 0.0, 0.0], [Font::ACCENT, 0.0, 0.0], [Font::SPACE, 0.0, 0.0]], Font::adjustments($taking, $text));
    }

    public function testAGlyphThatALookupLeavesOutDoesNotStartAPair(): void
    {
        // The accent with the A behind it would form a pair, was the accent not left out.
        $subtable = Layout::pairPosition(Layout::coverage([Font::ACCENT, Font::A]), 0x0004, 0x0004, [[[Font::A, [0], [-70]]], []]);
        $lookup = ['type' => 2, 'flag' => self::IGNORE_MARKS, 'subtables' => [$subtable]];
        $tables = ['GDEF' => Font::glyphClasses(), 'GPOS' => Font::positioning(['kern' => ['pair' => $lookup]])];

        self::assertSame([[Font::ACCENT, 0.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($tables, Font::MARK . 'A'));
    }

    public function testAMarkFilteringSetLimitsALookupToItsMarks(): void
    {
        // Another accent forms the first mark filtering set. The lookup steps over every other mark, such
        // as the accent of the test glyphs, while the marks of the set take part.
        $glyphIds = [0x0300 => Font::ANOTHER_ACCENT] + Font::GLYPH_IDS;
        $subtable = Layout::pairPosition(Layout::coverage([Font::C]), 0x0004, 0x0000, [[[Font::A, [55], []]]]);
        $lookup = ['type' => 2, 'flag' => 0x0010, 'markFilteringSet' => 0, 'subtables' => [$subtable]];
        $tables = ['GDEF' => Font::glyphClasses(), 'GPOS' => Font::positioning(['kern' => ['pair' => $lookup]])];

        self::assertSame([[Font::C, 55.0, 0.0], [Font::ACCENT, 0.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($tables, 'C' . Font::MARK . 'A', $glyphIds));
        self::assertSame([[Font::C, 0.0, 0.0], [Font::ANOTHER_ACCENT, 0.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($tables, "C\u{0300}A", $glyphIds));
    }

    public function testAMarkAttachmentTypeDecidesWhichMarksAreLeftOut(): void
    {
        // The accent belongs to the first mark attachment class, so a lookup of that type steps over every
        // other mark, such as another accent of the second class.
        $glyphIds = [0x0300 => Font::ANOTHER_ACCENT] + Font::GLYPH_IDS;
        $subtable = Layout::pairPosition(Layout::coverage([Font::SPACE]), 0x0004, 0x0000, [[[Font::A, [40], []]]]);
        $lookup = ['type' => 2, 'flag' => 1 << 8, 'subtables' => [$subtable]];
        $tables = ['GDEF' => Font::glyphClasses(), 'GPOS' => Font::positioning(['kern' => ['pair' => $lookup]])];

        self::assertSame([[Font::SPACE, 40.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($tables, ' A', $glyphIds));
        self::assertSame([[Font::SPACE, 0.0, 0.0], [Font::ACCENT, 0.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($tables, ' ' . Font::MARK . 'A', $glyphIds));
        self::assertSame([[Font::SPACE, 40.0, 0.0], [Font::ANOTHER_ACCENT, 0.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($tables, " \u{0300}A", $glyphIds));
    }

    public function testWithoutGlyphClassesTheMarksOfATextAreKnownByTheirCharacters(): void
    {
        $lookup = self::pairs(Font::D, self::IGNORE_MARKS, 0x0004, [[Font::SPACE, [70], [0]]]);
        $tables = ['GPOS' => Font::positioning(['kern' => ['pair' => $lookup]])];

        self::assertSame(
            [[Font::D, 70.0, 0.0], [Font::ACCENT, 0.0, 0.0], [Font::SPACE, 0.0, 0.0]],
            Font::adjustments($tables, 'D' . Font::MARK . ' ')
        );
    }

    public function testTheLegacyKernTableKernsPairs(): void
    {
        $tables = ['kern' => Layout::legacyKern([[Font::A, Font::B, -120], [Font::A, Font::C, -30], [Font::V, Font::W, -200]])];

        self::assertSame([[Font::A, -120.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'AB'));
        self::assertSame([[Font::A, -30.0, 0.0], [Font::C, 0.0, 0.0]], Font::adjustments($tables, 'AC'));
        self::assertSame([[Font::V, -200.0, 0.0], [Font::W, 0.0, 0.0]], Font::adjustments($tables, 'VW'));
        self::assertSame([[Font::B, 0.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($tables, 'BA'));
    }

    public function testTheLegacyKernTableKernsByClasses(): void
    {
        // A and B are of the first left class and C and D of the second; A is the first right class and
        // B the second. An adjustment lies at the left class, then the right class.
        $adjustments = [0, 0, 0, 0, -90, 0, -45, 0, 0, 0, 0, 0];
        $tables = ['kern' => Layout::legacyKernByClasses(1, [1, 1, 2, 2, 3], 1, [1, 2, 0, 0, 0], 3, $adjustments)];

        self::assertSame([[Font::A, -90.0, 0.0], [Font::A, 0.0, 0.0]], Font::adjustments($tables, 'AA'));
        self::assertSame([[Font::C, -45.0, 0.0], [Font::D, 0.0, 0.0]], Font::adjustments($tables, 'CD'));
        self::assertSame([[Font::C, 0.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'CB'));

        // A glyph that a class table does not name takes no part, although its column would hold a value.
        self::assertSame([[Font::C, 0.0, 0.0], [Font::SPACE, 0.0, 0.0]], Font::adjustments($tables, 'C '));
    }

    public function testTheLegacyKernTableKernsAcrossMarks(): void
    {
        $tables = ['kern' => Layout::legacyKern([[Font::A, Font::B, -120]])];

        self::assertSame([[Font::A, -120.0, 0.0], [Font::ACCENT, 0.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'A' . Font::MARK . 'B'));
    }

    public function testTheLegacyKernTableYieldsToAKerningFeature(): void
    {
        $legacy = Layout::legacyKern([[Font::A, Font::B, -120]]);
        $pairs = self::pairs(Font::A, 0, 0x0000, [[Font::B, [-50], []]]);

        // A GPOS kerning feature takes the place of the legacy table...
        $tables = ['GPOS' => Font::positioning(['kern' => ['pairs' => $pairs]]), 'kern' => $legacy];

        self::assertSame([[Font::A, -50.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'AB'));

        // ...while any other feature leaves it in force.
        $space = self::adjust([Font::SPACE], 0x0004, [-20]);
        $tables = ['GPOS' => Font::positioning(['dist' => ['space' => $space]]), 'kern' => $legacy];

        self::assertSame([[Font::A, -120.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'AB'));
        self::assertSame([[Font::A, 0.0, 0.0], [Font::SPACE, -20.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'A B'));
    }

    public function testABrokenTableIsLeftOutWhileTheOthersStillWork(): void
    {
        // A kern table that claims 127 subtables it does not have.
        $broken = "\x00\x00\x00\x7F";
        $pairs = self::pairs(Font::A, 0, 0x0000, [[Font::B, [-50], []]]);

        $tables = ['GPOS' => Font::positioning(['kern' => ['pairs' => $pairs]]), 'kern' => $broken];

        self::assertSame([[Font::A, -50.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments($tables, 'AB'));
        self::assertSame([[Font::A, 0.0, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments(['kern' => $broken], 'AB'));
    }

    public function testAdjustmentsAreGivenExactlyInThousandthsOfTheFontSize(): void
    {
        // 150 of 2048 font units are 73.2421875 thousandths, none of which is rounded away.
        $pairs = self::pairs(Font::A, 0, 0x0004, [[Font::B, [-150], [0]]]);

        self::assertSame([[Font::A, -73.2421875, 0.0], [Font::B, 0.0, 0.0]], Font::adjustments(['GPOS' => Font::positioning(['kern' => ['pairs' => $pairs]])], 'AB', null, 2048));

        // One of 2000 font units is half a thousandth.
        $features = ['up' => self::adjust([Font::A], 0x0001, [1]), 'down' => self::adjust([Font::B], 0x0001, [-1])];
        $tables = ['GPOS' => Font::positioning(['kern' => $features])];

        self::assertSame([[Font::A, 0.0, 0.5], [Font::B, 0.0, -0.5]], Font::adjustments($tables, 'AB', null, 2000));
    }

    /**
     * Single positioning, format 1.
     *
     * @param list<int> $covered
     * @param list<int> $values in the order of the bits of the format
     *
     * @return array{type: int, subtables: list<string>, flag?: int, markFilteringSet?: int}
     */
    private static function adjust(array $covered, int $format, array $values): array
    {
        return ['type' => 1, 'subtables' => [Layout::singlePosition(Layout::coverage($covered), $format, $values)]];
    }

    /**
     * A pair lookup of format 1 that changes advances, for one first glyph with its pairs.
     *
     * @param int $first the glyph the pairs start with
     * @param list<array{0: int, 1: list<int>, 2: list<int>}> $pairs second glyph, values of the first glyph and values of the second glyph
     *
     * @return array{type: int, flag: int, subtables: list<string>}
     */
    private static function pairs(int $first, int $flag, int $secondFormat, array $pairs): array
    {
        $subtable = Layout::pairPosition(Layout::coverage([$first]), 0x0004, $secondFormat, [$pairs]);

        return ['type' => 2, 'flag' => $flag, 'subtables' => [$subtable]];
    }

    /**
     * The tables of a font whose only adjustment is a pair lookup in a GPOS kerning feature.
     *
     * @param array{type: int, flag: int, subtables: list<string>} $lookup
     *
     * @return array<string, string> by tag
     */
    private static function withPair(array $lookup): array
    {
        return ['GPOS' => Font::positioning(['kern' => ['pair' => $lookup]])];
    }

    /**
     * The tables of a font whose test ligatures come before the adjustments of a GPOS table.
     *
     * @return array<string, string> by tag
     */
    private static function withLigatures(string $positioning): array
    {
        return ['GSUB' => Font::substitution(['liga' => ['ligatures' => Font::ligatures()]]), 'GPOS' => $positioning];
    }
}
