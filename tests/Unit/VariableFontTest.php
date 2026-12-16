<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Font\TrueTypeFontAsset;
use Kalle\Pdf\Internal\Font\TrueTypeGlyph;
use Kalle\Pdf\Internal\Text\FontShaper;
use Kalle\Pdf\Tests\Support\OpenTypeLayoutFixture as Layout;
use Kalle\Pdf\Tests\Support\TestFont as Font;
use Kalle\Pdf\Tests\Support\VariableFontFixture as Variable;
use PHPUnit\Framework\TestCase;

use function array_fill;
use function array_map;
use function array_replace;
use function pack;

/**
 * A variable font of the test glyphs with two axes. Weight runs from 100 to 900 around 400, and the mapping
 * of its `avar` table stretches it: a quarter of the way up is half as much again, and half the way up is all
 * of it. Width runs from 75 to 125 around 100 and is mapped to itself. Every number below follows from the
 * arithmetic of the rasterizer and the shaper of a browser, which the generator computes with.
 */
final class VariableFontTest extends TestCase
{
    private const array AXES = [['wght', 100.0, 400.0, 900.0], ['wdth', 75.0, 100.0, 125.0]];

    /** Weight: a quarter is half, and half is whole. */
    private const array WEIGHT_MAP = [
        [-Variable::ONE, -Variable::ONE],
        [0, 0],
        [4096, 8192],
        [8192, Variable::ONE],
        [Variable::ONE, Variable::ONE],
    ];

    /** The glyphs A, B, C and D. */
    private const array GLYPHS = [Font::A, Font::B, Font::C, Font::D];

    protected function tearDown(): void
    {
        Font::removeWrittenFiles();
    }

    public function testAdvancesFollowThePlaceOnTheAxes(): void
    {
        $store = Variable::store(self::regions(), [
            [[0, 1, 2], [[200, -50, 40], [100, 0, 0], [60, 30, 0]]],
            [[3], [[-80]]],
        ]);
        // A takes the first delta set, B the second and C the third; D the one of the light weights.
        $map = Variable::indexMap([[0, 0], [0, 0], [0, 1], [0, 2], [1, 0], ...array_fill(0, 13, [0, 2])]);
        $tables = ['HVAR' => Variable::horizontalVariations($store, $map)];

        self::assertSame([600.0, 600.0, 600.0, 600.0], self::widths(self::font($tables)));

        // A quarter of the way up, which the mapping makes half: every region applies by its share.
        self::assertSame([740.0, 650.0, 630.0, 600.0], self::widths(self::font($tables, ['wght' => 525.0])));

        // Half the way up is the whole way after the mapping: the region that peaks halfway is over.
        self::assertSame([800.0, 700.0, 660.0, 600.0], self::widths(self::font($tables, ['wght' => 650.0])));

        // A value beyond the range of its axis is limited to it.
        self::assertSame([800.0, 700.0, 660.0, 600.0], self::widths(self::font($tables, ['wght' => 5000.0])));

        // Below the default, halfway down takes half of the light deltas; −39.5 rounds to −40.
        self::assertSame([600.0, 600.0, 600.0, 560.0], self::widths(self::font($tables, ['wght' => 250.0])));
        self::assertSame([600.0, 600.0, 600.0, 520.0], self::widths(self::font($tables, ['wght' => 0.0])));

        // Width moves A and C; a half of 30 is 15.5, which rounds to 15.
        self::assertSame([575.0, 600.0, 615.0, 600.0], self::widths(self::font($tables, ['wdth' => 112.5])));

        // A region that starts at the default takes no share below it.
        self::assertSame([600.0, 600.0, 600.0, 600.0], self::widths(self::font($tables, ['wdth' => 87.5])));

        // Both axes at once.
        self::assertSame([775.0, 700.0, 675.0, 600.0], self::widths(self::font($tables, ['wght' => 650.0, 'wdth' => 112.5])));

        // Values that name the defaults stand at the default instance.
        self::assertSame([600.0, 600.0, 600.0, 600.0], self::widths(self::font($tables, ['wght' => 400.0, 'wdth' => 100.0])));
    }

    public function testAnAdvanceWithoutAMapTakesTheDeltaSetOfItsGlyph(): void
    {
        $tables = ['HVAR' => Variable::horizontalVariations(Variable::store([self::weight(0, Variable::ONE, Variable::ONE)], [[[0], [[0], [200], [100], [60]]]]))];

        // A glyph behind the last row of the set has no delta.
        self::assertSame([700.0, 650.0, 630.0, 600.0], self::widths(self::font($tables, ['wght' => 525.0])));
    }

    public function testAnAdvanceWithoutHorizontalVariationsComesFromTheGlyphVariations(): void
    {
        // The variations of a glyph move the phantom point behind its advance.
        $outlines = self::outlines([Font::A => Variable::simpleGlyph([3], [[0, 0], [500, 0], [500, 700], [0, 700]])]);
        $tables = ['gvar' => Variable::glyphVariations(2, [], [
            1 => [['peak' => [Variable::ONE, 0], 'x' => [0, 0, 0, 0, 0, 120, 0, 0], 'y' => [0, 0, 0, 0, 0, 0, 0, 0]]],
        ], count(Font::WIDTHS))];

        self::assertSame(600.0, self::font($tables, [], $outlines)->widthForGlyphId(Font::A));
        self::assertSame(660.0, self::font($tables, ['wght' => 525.0], $outlines)->widthForGlyphId(Font::A));
        self::assertSame(720.0, self::font($tables, ['wght' => 650.0], $outlines)->widthForGlyphId(Font::A));
    }

    public function testTheOutlineOfAGlyphCarriesTheVariationsOfItsTuples(): void
    {
        // The tuples name the points 1 and 2 alone; the points next to them take what lies between.
        $outlines = self::outlines([Font::A => Variable::simpleGlyph([3], [[0, 0], [500, 0], [500, 700], [0, 700]])]);
        $tables = ['gvar' => Variable::glyphVariations(2, [[Variable::ONE, 0]], [
            1 => [['shared' => 0, 'points' => [1, 2], 'x' => [40, 40], 'y' => [0, 30]]],
        ], count(Font::WIDTHS))];

        self::assertSame([[0, 0], [500, 0], [500, 700], [0, 700]], self::points(self::font($tables, [], $outlines), Font::A, $outlines));
        // The points next to them take the same movement, as the interpolation of a font moves them.
        self::assertSame([[20, 0], [520, 0], [520, 715], [20, 715]], self::points(self::font($tables, ['wght' => 525.0], $outlines), Font::A, $outlines));
        self::assertSame([[40, 0], [540, 0], [540, 730], [40, 730]], self::points(self::font($tables, ['wght' => 650.0], $outlines), Font::A, $outlines));
    }

    public function testATupleWithAnIntermediateRangeAppliesBetweenItsStartAndItsEnd(): void
    {
        // The tuple peaks a quarter of the way up and is over at half the way.
        $outlines = self::outlines([Font::A => Variable::simpleGlyph([3], [[0, 0], [500, 0], [500, 700], [0, 700]])]);
        $tables = ['gvar' => Variable::glyphVariations(2, [], [
            1 => [['peak' => [4096, 0], 'start' => [0, 0], 'end' => [8192, 0], 'points' => [0, 1, 2, 3], 'x' => [0, 40, 40, 0], 'y' => [0, 0, 0, 0]]],
        ], count(Font::WIDTHS))];
        $square = [[0, 0], [500, 0], [500, 700], [0, 700]];

        self::assertSame($square, self::points(self::font($tables, [], $outlines), Font::A, $outlines));

        // A tenth of the way: 425 is a twentieth before the mapping.
        self::assertSame([[0, 0], [516, 0], [516, 700], [0, 700]], self::points(self::font($tables, ['wght' => 425.0], $outlines), Font::A, $outlines));

        // The peak: 462.5 is an eighth before the mapping.
        self::assertSame([[0, 0], [540, 0], [540, 700], [0, 700]], self::points(self::font($tables, ['wght' => 462.5], $outlines), Font::A, $outlines));

        // Behind the peak the share falls: 500 is two fifths after the mapping, as far from the end as from the start.
        self::assertSame([[0, 0], [516, 0], [516, 700], [0, 700]], self::points(self::font($tables, ['wght' => 500.0], $outlines), Font::A, $outlines));

        // The end, and beyond it.
        self::assertSame($square, self::points(self::font($tables, ['wght' => 525.0], $outlines), Font::A, $outlines));
        self::assertSame($square, self::points(self::font($tables, ['wght' => 900.0], $outlines), Font::A, $outlines));
    }

    public function testTheComponentsOfACompositeGlyphCarryTheVariations(): void
    {
        $outlines = self::outlines([
            Font::B => Variable::simpleGlyph([3], [[0, 0], [500, 0], [500, 700], [0, 700]]),
            Font::ANOTHER_B => Variable::compositeGlyph([[Font::B, 100, 50]]),
        ]);
        $tables = ['gvar' => Variable::glyphVariations(2, [], [
            16 => [['peak' => [Variable::ONE, 0], 'x' => [20, 0, 0, 0, 0], 'y' => [10, 0, 0, 0, 0]]],
        ], count(Font::WIDTHS))];

        self::assertSame([100, 50], self::placement(self::font($tables, [], $outlines), $outlines));
        self::assertSame([110, 55], self::placement(self::font($tables, ['wght' => 525.0], $outlines), $outlines));
        self::assertSame([120, 60], self::placement(self::font($tables, ['wght' => 650.0], $outlines), $outlines));
    }

    public function testMetricsFollowThePlaceOnTheAxes(): void
    {
        $store = Variable::store([self::weight(0, Variable::ONE, Variable::ONE)], [[[0], [[120], [-40], [30], [-30]]]]);
        $tables = ['MVAR' => Variable::metricVariations([['hasc', 0, 0], ['hdsc', 0, 1], ['xhgt', 0, 2], ['cpht', 0, 3]], $store)];
        $vertical = [
            'ascent' => 800, 'descent' => -200, 'lineGap' => 0, 'capHeight' => 700, 'xHeight' => 500,
            'strikeoutPosition' => 250, 'strikeoutThickness' => 40, 'underlinePosition' => -100, 'underlineThickness' => 40,
            'useTypoMetrics' => true,
        ];

        $default = self::font($tables, [], null, $vertical);
        self::assertSame([800, -200, 500, 700], [$default->ascent, $default->descent, $default->xHeight, $default->capHeight]);

        $half = self::font($tables, ['wght' => 525.0], null, $vertical);
        self::assertSame([860, -220, 515, 685], [$half->ascent, $half->descent, $half->xHeight, $half->capHeight]);

        $whole = self::font($tables, ['wght' => 650.0], null, $vertical);
        self::assertSame([920, -240, 530, 670], [$whole->ascent, $whole->descent, $whole->xHeight, $whole->capHeight]);
        self::assertSame(['ascent' => 920, 'descent' => -240, 'lineGap' => 0], $whole->typoLineMetrics);
    }

    public function testKerningCarriesTheDeltasOfItsVariationIndexes(): void
    {
        $store = Variable::store([self::weight(0, Variable::ONE, Variable::ONE), self::width(0, Variable::ONE, Variable::ONE)], [
            [[0, 1], [[-100, 0], [-10, 0], [-5, 0]]],
            [[1], [[-40]]],
        ]);
        $pairs = Layout::pairsWithVariationIndexes(Layout::coverage([Font::A, Font::B]), [
            [[Font::V, -100, [0, 0]], [Font::W, 0, [0, 1]]],
            [[Font::C, -20, [0, 2]]],
        ]);
        $classes = Layout::pairsByClassesWithVariationIndexes(Layout::coverage([Font::C, Font::D]), 2, 2, Layout::classDefinition([Font::C => 1]), Layout::classDefinition([Font::D => 1]), [
            [1, 1, 0, [1, 0]],
            [0, 1, 10, null],
        ]);
        $single = Layout::singlePositionWithVariationIndex(Layout::coverage([Font::SPACE]), -30, [0, 1]);
        $tables = [
            'GDEF' => Variable::glyphDefinitionWithStore(null, $store),
            'GPOS' => Font::positioning(['kern' => [
                'pairs' => ['type' => 2, 'subtables' => [$pairs]],
                'classes' => ['type' => 2, 'subtables' => [$classes]],
                'single' => ['type' => 1, 'subtables' => [$single]],
            ]]),
        ];

        $texts = ['AV', 'AW', 'BC', 'CD', 'DD', 'A B'];

        $none = [0.0, 0.0];
        self::assertSame([[-100.0, 0.0], $none, [-20.0, 0.0], $none, [10.0, 0.0], [0.0, -30.0, 0.0]], self::kerning(self::font($tables), ...$texts));
        self::assertSame([[-200.0, 0.0], [-10.0, 0.0], [-25.0, 0.0], $none, [10.0, 0.0], [0.0, -40.0, 0.0]], self::kerning(self::font($tables, ['wght' => 650.0]), ...$texts));

        // A delta keeps its fractions, which the size of the text scales.
        self::assertSame([[-150.0, 0.0], [-5.0, 0.0], [-22.5, 0.0], $none, [10.0, 0.0], [0.0, -35.0, 0.0]], self::kerning(self::font($tables, ['wght' => 525.0]), ...$texts));

        // Only the pairs by classes name a delta set of the width.
        self::assertSame([[-100.0, 0.0], $none, [-20.0, 0.0], [-20.0, 0.0], [10.0, 0.0], [0.0, -30.0, 0.0]], self::kerning(self::font($tables, ['wdth' => 112.5]), ...$texts));
    }

    public function testAKerningDeltaKeepsAHalfThatTheShaperWouldRoundUp(): void
    {
        // The shaper of a browser rounds −2.5 to −2, towards positive infinity, and a layout that keeps the
        // half is as long as one that does.
        $store = Variable::store([self::weight(0, Variable::ONE, Variable::ONE)], [[[0], [[-5]]]]);
        $pairs = Layout::pairsWithVariationIndexes(Layout::coverage([Font::A]), [[[Font::V, 0, [0, 0]]]]);
        $tables = [
            'GDEF' => Variable::glyphDefinitionWithStore(null, $store),
            'GPOS' => Font::positioning(['kern' => ['pairs' => ['type' => 2, 'subtables' => [$pairs]]]]),
        ];

        self::assertSame([[0.0, 0.0]], self::kerning(self::font($tables), 'AV'));
        self::assertSame([[-2.5, 0.0]], self::kerning(self::font($tables, ['wght' => 525.0]), 'AV'));
        self::assertSame([[-5.0, 0.0]], self::kerning(self::font($tables, ['wght' => 650.0]), 'AV'));
    }

    public function testFeaturesAreReplacedWhereTheConditionsHold(): void
    {
        // `liga` is the first feature and `calt` the second; the lookup of the ligatures is the first.
        $gsub = Font::substitution([
            'liga' => ['ligatures' => Font::ligatures()],
            'calt' => ['alternate' => ['type' => 1, 'subtables' => [Layout::singleByCoverageIndex(Layout::coverage([Font::A, Font::B]), [Font::ANOTHER_A, Font::ANOTHER_B])]]],
        ]);
        // From half the way up in weight there are no ligatures and no alternates. Wide, or lighter than
        // half the way, the ligature feature applies the alternates. Where a value that the store moves stands
        // above zero, the alternates come with the ligatures. Light and narrow at once, nothing applies.
        $table = Variable::withFeatureVariations($gsub, Variable::featureVariations([
            ['conditions' => [Variable::rangeCondition(0, 8192, Variable::ONE)], 'features' => [[0, []], [1, null]]],
            ['conditions' => [Variable::orCondition([Variable::rangeCondition(1, 8192, Variable::ONE), Variable::negateCondition(Variable::rangeCondition(0, -8192, Variable::ONE))])], 'features' => [[0, [1]]]],
            ['conditions' => [Variable::valueCondition(-3, 0, 0)], 'features' => [[1, [0, 1]]]],
            ['conditions' => [Variable::andCondition([Variable::rangeCondition(0, -Variable::ONE, -1), Variable::rangeCondition(1, -Variable::ONE, -1)])], 'features' => [[0, []], [1, []]]],
        ]));
        $tables = ['GSUB' => $table, 'GDEF' => Variable::glyphDefinitionWithStore(null, Variable::store([self::weight(0, Variable::ONE, Variable::ONE)], [[[0], [[40]]]]))];

        $ligature = [[Font::FI, [0x66, 0x69]]];
        $letters = [[Font::F, [0x66]], [Font::I, [0x69]]];
        $otherA = [[Font::ANOTHER_A, [0x41]]];
        $plainA = [[Font::A, [0x41]]];

        self::assertSame([$ligature, $otherA], self::glyphs(self::font($tables), 'fi', 'A'));
        self::assertSame([$letters, $plainA], self::glyphs(self::font($tables, ['wght' => 650.0]), 'fi', 'A'));
        self::assertSame([$letters, $plainA], self::glyphs(self::font($tables, ['wght' => 525.0]), 'fi', 'A'));

        // 500 is a fifth of the way, which the mapping makes two fifths: the value stands at 13.
        self::assertSame([$ligature, $otherA], self::glyphs(self::font($tables, ['wght' => 500.0]), 'fi', 'A'));

        self::assertSame([$letters, $otherA], self::glyphs(self::font($tables, ['wght' => 0.0]), 'fi', 'A'));
        self::assertSame([$letters, $otherA], self::glyphs(self::font($tables, ['wdth' => 112.5]), 'fi', 'A'));

        // The first record whose conditions hold is the one that counts.
        self::assertSame([$letters, $plainA], self::glyphs(self::font($tables, ['wght' => 650.0, 'wdth' => 112.5]), 'fi', 'A'));

        // Light, though not by half, and narrow: the fourth record leaves both features without lookups.
        self::assertSame([$letters, $plainA], self::glyphs(self::font($tables, ['wght' => 375.0, 'wdth' => 87.5]), 'fi', 'A'));
    }

    public function testARecordWhoseConditionsHoldAtTheDefaultInstanceAppliesThere(): void
    {
        $gsub = Font::substitution(['liga' => ['ligatures' => Font::ligatures()]]);

        $aroundTheDefault = ['GSUB' => Variable::withFeatureVariations($gsub, Variable::featureVariations([
            ['conditions' => [Variable::rangeCondition(0, -Variable::ONE, Variable::ONE)], 'features' => [[0, []]]],
        ]))];
        self::assertSame([[[Font::F, [0x66]], [Font::I, [0x69]]]], self::glyphs(self::font($aroundTheDefault), 'fi'));

        // A value that no delta moves decides on its own: one above zero holds, one below never does.
        $positive = ['GSUB' => Variable::withFeatureVariations($gsub, Variable::featureVariations([
            ['conditions' => [Variable::valueCondition(5)], 'features' => [[0, []]]],
        ]))];
        self::assertSame([[[Font::F, [0x66]], [Font::I, [0x69]]]], self::glyphs(self::font($positive), 'fi'));

        $negative = ['GSUB' => Variable::withFeatureVariations($gsub, Variable::featureVariations([
            ['conditions' => [Variable::valueCondition(-5)], 'features' => [[0, []]]],
        ]))];
        self::assertSame([[[Font::FI, [0x66, 0x69]]]], self::glyphs(self::font($negative), 'fi'));

        // A record without conditions holds everywhere, also at the default instance.
        $always = ['GSUB' => Variable::withFeatureVariations($gsub, Variable::featureVariations([
            ['conditions' => [], 'features' => [[0, []]]],
        ]))];
        self::assertSame([[[Font::F, [0x66]], [Font::I, [0x69]]]], self::glyphs(self::font($always), 'fi'));
    }

    public function testAFeatureTakesOtherLookupsWhereTheConditionsHold(): void
    {
        // The alternates form a lookup that no feature names; the ligatures are the first feature.
        $gsub = Font::substitution(['liga' => ['ligatures' => Font::ligatures()]], null, [
            'alternate' => ['type' => 1, 'subtables' => [Layout::singleByCoverageIndex(Layout::coverage([Font::A]), [Font::ANOTHER_A])]],
        ]);
        $ligature = [[Font::A, [0x41]], [Font::FI, [0x66, 0x69]]];
        $heavy = [[Font::ANOTHER_A, [0x41]], [Font::FI, [0x66, 0x69]]];
        $letters = [[Font::ANOTHER_A, [0x41]], [Font::F, [0x66]], [Font::I, [0x69]]];

        // From half the way up, the feature keeps its lookup and takes the alternates.
        $added = ['GSUB' => Variable::withFeatureVariations($gsub, Variable::featureVariations([], [
            [0, ['flags' => 1, 'conditions' => [[Variable::rangeCondition(0, 8192, Variable::ONE), [1]]]]],
        ]))];
        self::assertSame([$ligature], self::glyphs(self::font($added), 'Afi'));
        self::assertSame([$heavy], self::glyphs(self::font($added, ['wght' => 525.0]), 'Afi'));

        // Without its own lookup, a feature has only those that the conditions add.
        $replaced = ['GSUB' => Variable::withFeatureVariations($gsub, Variable::featureVariations([], [
            [0, ['flags' => 0, 'conditions' => [[Variable::rangeCondition(1, 8192, Variable::ONE), [0]]]]],
        ]))];
        self::assertSame([[[Font::A, [0x41]], [Font::F, [0x66]], [Font::I, [0x69]]]], self::glyphs(self::font($replaced), 'Afi'));
        self::assertSame([$ligature], self::glyphs(self::font($replaced, ['wdth' => 112.5]), 'Afi'));

        // A condition that is not there holds always.
        $always = ['GSUB' => Variable::withFeatureVariations($gsub, Variable::featureVariations([], [
            [0, ['flags' => 0, 'conditions' => [[null, [0]]]]],
        ]))];
        self::assertSame([$ligature], self::glyphs(self::font($always), 'Afi'));
        self::assertSame([$ligature], self::glyphs(self::font($always, ['wght' => 900.0]), 'Afi'));

        // A record without a table leaves the feature without lookups; the first record of a feature counts.
        $none = ['GSUB' => Variable::withFeatureVariations($gsub, Variable::featureVariations([], [
            [0, null],
            [0, ['flags' => 1, 'conditions' => [[null, [1]]]]],
        ]))];
        self::assertSame([[[Font::A, [0x41]], [Font::F, [0x66]], [Font::I, [0x69]]]], self::glyphs(self::font($none), 'Afi'));
        self::assertSame([[[Font::A, [0x41]], [Font::F, [0x66]], [Font::I, [0x69]]]], self::glyphs(self::font($none, ['wght' => 900.0]), 'Afi'));

        // Both kinds of record: the lookups of the feature that the first record put in its place are the ones it keeps.
        $both = ['GSUB' => Variable::withFeatureVariations($gsub, Variable::featureVariations(
            [['conditions' => [Variable::rangeCondition(0, 8192, Variable::ONE)], 'features' => [[0, []]]]],
            [[0, ['flags' => 1, 'conditions' => [[null, [1]]]]]],
        ))];
        self::assertSame([$heavy], self::glyphs(self::font($both), 'Afi'));
        self::assertSame([$letters], self::glyphs(self::font($both, ['wght' => 525.0]), 'Afi'));
    }

    public function testKerningFollowsTheFeatureVariations(): void
    {
        // A second kerning lookup that no feature names tightens the pair further.
        $gpos = Font::positioning(['kern' => ['pairs' => Font::kerning([[Font::A, Font::V, -100]])]], null, [
            'tighter' => Font::kerning([[Font::A, Font::V, -40]]),
        ]);
        $table = Variable::withFeatureVariations($gpos, Variable::featureVariations(
            [['conditions' => [Variable::rangeCondition(0, 8192, Variable::ONE)], 'features' => [[0, null]]]],
            [[0, ['flags' => 1, 'conditions' => [[Variable::rangeCondition(1, 8192, Variable::ONE), [1]]]]]],
        ));
        $tables = ['GPOS' => $table];

        self::assertSame([[-100.0, 0.0]], self::kerning(self::font($tables), 'AV'));
        self::assertSame([[-140.0, 0.0]], self::kerning(self::font($tables, ['wdth' => 112.5]), 'AV'));
        self::assertSame([[0.0, 0.0]], self::kerning(self::font($tables, ['wght' => 650.0]), 'AV'));

        // Heavy and wide: the feature without its own lookups keeps those of the condition alone.
        self::assertSame([[-40.0, 0.0]], self::kerning(self::font($tables, ['wght' => 650.0, 'wdth' => 112.5]), 'AV'));
    }

    public function testVariationsThatTurnOutBrokenAreLeftOut(): void
    {
        $gsub = Font::substitution(['liga' => ['ligatures' => Font::ligatures()]]);
        $ligature = [[Font::FI, [0x66, 0x69]]];

        // The offset of the variations runs past the end of the table.
        $beyond = Variable::withFeatureVariationsAt($gsub, 100000);
        self::assertSame([$ligature], self::glyphs(self::font(['GSUB' => $beyond]), 'fi'));

        // The conditions of a record lie past the end of the table: the variations are dropped as a whole,
        // also the record behind them that would leave the ligature feature without lookups.
        $broken = pack('nnN', 1, 0, 2)
            . pack('N2', 100000, 0)
            . pack('N2', 0, 24)
            . pack('Nn', 0x00010000, 1) . pack('nN', 0, 12) . pack('n2', 0, 0);
        self::assertSame([$ligature], self::glyphs(self::font(['GSUB' => Variable::withFeatureVariations($gsub, $broken)]), 'fi'));
    }

    /**
     * The four regions of the tests: weight above the default up to its maximum, width above the default,
     * weight peaking halfway up, and weight below the default.
     *
     * @return list<list<array{0:int, 1:int, 2:int}>>
     */
    private static function regions(): array
    {
        return [
            self::weight(0, Variable::ONE, Variable::ONE),
            self::width(0, Variable::ONE, Variable::ONE),
            self::weight(0, 8192, Variable::ONE),
            self::weight(-Variable::ONE, -Variable::ONE, 0),
        ];
    }

    /**
     * A region that varies on the weight axis alone: its start, peak and end in 2.14.
     *
     * @return list<array{0:int, 1:int, 2:int}>
     */
    private static function weight(int $start, int $peak, int $end): array
    {
        return [[$start, $peak, $end], [0, 0, 0]];
    }

    /**
     * A region that varies on the width axis alone: its start, peak and end in 2.14.
     *
     * @return list<array{0:int, 1:int, 2:int}>
     */
    private static function width(int $start, int $peak, int $end): array
    {
        return [[0, 0, 0], [$start, $peak, $end]];
    }

    /**
     * @param array<string, string> $tables by tag
     * @param array<string, float> $axisValues by tag
     * @param null|list<string> $outlines the data of each glyph, by glyph id
     * @param null|array{ascent:int, descent:int, lineGap:int, capHeight:int, xHeight:int, strikeoutPosition:int, strikeoutThickness:int, underlinePosition:int, underlineThickness:int, useTypoMetrics?:bool} $vertical
     */
    private static function font(array $tables, array $axisValues = [], ?array $outlines = null, ?array $vertical = null): TrueTypeFontAsset
    {
        return Font::variableFont(
            ['fvar' => Variable::axes(self::AXES), 'avar' => Variable::mapping([self::WEIGHT_MAP, []])] + $tables,
            $axisValues,
            $outlines,
            $vertical
        );
    }

    /**
     * @param array<int, string> $glyphs their data by glyph id; the others have no outline
     *
     * @return non-empty-list<string>
     */
    private static function outlines(array $glyphs): array
    {
        return array_values(array_replace(array_fill(0, count(Font::WIDTHS), ''), $glyphs));
    }

    /**
     * @return list<float>
     */
    private static function widths(TrueTypeFontAsset $font): array
    {
        return array_map(static fn (int $glyphId): float => $font->widthForGlyphId($glyphId), self::GLYPHS);
    }

    /**
     * The points of a glyph at the location of the font.
     *
     * @param list<string> $outlines the data of the glyphs of the default instance
     *
     * @return list<array{0:int, 1:int}>
     */
    private static function points(TrueTypeFontAsset $font, int $glyphId, array $outlines): array
    {
        return TrueTypeGlyph::parse(self::glyphData($font, $glyphId, $outlines))->points;
    }

    /**
     * Where the composite glyph of the tests places its component at the location of the font.
     *
     * @param list<string> $outlines the data of the glyphs of the default instance
     *
     * @return array{0:int, 1:int}
     */
    private static function placement(TrueTypeFontAsset $font, array $outlines): array
    {
        $components = TrueTypeGlyph::parse(self::glyphData($font, Font::ANOTHER_B, $outlines))->components;
        self::assertNotNull($components, 'The glyph is a composite one.');

        return [$components[0]['arguments'][0], $components[0]['arguments'][1]];
    }

    /**
     * The data of a glyph: with the variations of the location, or those of the default instance, which are
     * the data of the font itself.
     *
     * @param list<string> $outlines the data of the glyphs of the default instance
     */
    private static function glyphData(TrueTypeFontAsset $font, int $glyphId, array $outlines): string
    {
        return $font->instance?->glyphData($glyphId) ?? $outlines[$glyphId];
    }

    /**
     * The kerning of each glyph of a text, in thousandths of the font size.
     *
     * @return list<list<float>>
     */
    private static function kerning(TrueTypeFontAsset $font, string ...$texts): array
    {
        return array_map(
            static fn (string $text): array => array_map(static fn (object $glyph): float => $glyph->kerning, FontShaper::shape($font, Font::codePoints($text))),
            array_values($texts)
        );
    }

    /**
     * The glyphs a text is shown as, each with the code points it stands for.
     *
     * @return list<list<array{0:int, 1:list<int>}>>
     */
    private static function glyphs(TrueTypeFontAsset $font, string ...$texts): array
    {
        return array_map(
            static fn (string $text): array => array_map(
                static fn (object $glyph): array => [$glyph->glyphId, $glyph->codePoints],
                FontShaper::shape($font, Font::codePoints($text))
            ),
            array_values($texts)
        );
    }
}
