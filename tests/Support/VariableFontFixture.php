<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Support;

use LogicException;

use function abs;
use function array_map;
use function array_reduce;
use function chr;
use function count;
use function implode;
use function max;
use function min;
use function pack;
use function round;
use function str_repeat;
use function strlen;
use function substr;
use function unpack;

/**
 * The tables of a variable font: the axes, their mapping, the stores of deltas, the glyph variations and the
 * feature variations, in the layouts of the OpenType specification. Each carries exactly what a test needs,
 * so the places on the axes and their deltas can be checked against numbers worked out by hand.
 */
final class VariableFontFixture
{
    /** 2.14: a whole unit. */
    public const int ONE = 16384;

    /** 16.16: a whole unit. */
    private const int FIXED_ONE = 65536;

    /**
     * An `fvar` table. The axes stand in the order given, which is the order of the coordinates of every
     * region and tuple.
     *
     * @param list<array{0:string, 1:float, 2:float, 3:float, 4?:int}> $axes tag, minimum, default and maximum in the units of the font, and the flags
     */
    public static function axes(array $axes): string
    {
        $records = '';

        foreach ($axes as [$tag, $minimum, $default, $maximum]) {
            $records .= $tag
                . pack('N3', ...array_map(self::fixed(...), [$minimum, $default, $maximum]))
                . pack('n2', 0, 256);
        }

        return pack('n4', 1, 0, 16, 2)
            . pack('n4', count($axes), 20, 0, 4 + (4 * count($axes)))
            . $records;
    }

    /**
     * An `avar` table of version 1.0: the mapping of each axis from a normalized coordinate to another, as
     * pairs in 2.14. An axis without pairs maps its coordinate to itself.
     *
     * @param list<list<array{0:int, 1:int}>> $maps the pairs of each axis, in the order of the axes
     */
    public static function mapping(array $maps): string
    {
        $table = pack('n4', 1, 0, 0, count($maps));

        foreach ($maps as $pairs) {
            $table .= pack('n', count($pairs));

            foreach ($pairs as [$from, $to]) {
                $table .= pack('n2', $from, $to);
            }
        }

        return $table;
    }

    /**
     * An item variation store: the regions in which deltas apply, and the delta sets as rows of one delta per
     * region they name.
     *
     * @param list<list<array{0:int, 1:int, 2:int}>> $regions for each region the start, peak and end of each axis in 2.14
     * @param list<array{0:list<int>, 1:list<list<int>>}> $dataSets the regions a set takes part in by index, and its rows
     */
    public static function store(array $regions, array $dataSets): string
    {
        $regionList = pack('n2', count($regions[0]), count($regions));

        foreach ($regions as $region) {
            foreach ($region as [$start, $peak, $end]) {
                $regionList .= pack('n3', $start, $peak, $end);
            }
        }

        // The offsets of the sets follow the header; the region list and the sets come behind them.
        $cursor = 8 + (4 * count($dataSets)) + strlen($regionList);
        $table = pack('nNn', 1, 8 + (4 * count($dataSets)), count($dataSets));
        $bodies = $regionList;

        foreach ($dataSets as [$regionIndexes, $rows]) {
            $body = self::deltaSet($regionIndexes, $rows);
            $table .= pack('N', $cursor);
            $cursor += strlen($body);
            $bodies .= $body;
        }

        return $table . $bodies;
    }

    /**
     * A delta set: the regions it names, and its rows of a delta for each of them. A delta is one byte long
     * while it fits into one; by default as few of them as possible are two bytes long.
     *
     * @param list<int> $regionIndexes
     * @param list<list<int>> $rows
     * @param null|int $wordCount how many deltas of a row are two bytes long
     * @param bool $long whether the two-byte deltas are words, and the one-byte deltas the halves of words
     */
    public static function deltaSet(array $regionIndexes, array $rows, ?int $wordCount = null, bool $long = false): string
    {
        $limit = $long ? 0x7FFF : 127;
        $wordCount ??= 0;

        foreach ($rows as $row) {
            foreach ($row as $position => $delta) {
                if (abs($delta) > $limit) {
                    $wordCount = max($wordCount, $position + 1);
                }
            }
        }

        $table = pack('n3', count($rows), $wordCount | ($long ? 0x8000 : 0), count($regionIndexes)) . pack('n*', ...$regionIndexes);

        foreach ($rows as $row) {
            foreach ($row as $position => $delta) {
                $table .= $position < $wordCount ? ($long ? pack('N', $delta) : pack('n', $delta)) : pack('c', $delta);
            }
        }

        return $table;
    }

    /**
     * A map of the outer and the inner index of the delta set of items in its first format: one entry per
     * item, as many bytes long as the largest needs.
     *
     * @param list<array{0:int, 1:int}> $entries by item
     */
    public static function indexMap(array $entries): string
    {
        $innerBits = 1;
        $inner = $entries === [] ? [] : array_map(static fn (array $entry): int => $entry[1], $entries);

        while ($inner !== [] && max($inner) >= 2 ** $innerBits) {
            ++$innerBits;
        }

        $packed = array_map(static fn (array $entry): int => ($entry[0] << $innerBits) | $entry[1], $entries);
        $length = $packed !== [] && max($packed) >= 256 ? 2 : 1;
        $table = pack('CCn', 0, ((($length - 1) & 3) << 4) | ($innerBits - 1), count($entries));

        foreach ($packed as $entry) {
            $table .= pack($length === 1 ? 'C' : 'n', $entry);
        }

        return $table;
    }

    /**
     * An `HVAR` table: how much the location changes each advance, with a map when the advances do not take
     * the delta set of their own glyph.
     */
    public static function horizontalVariations(string $store, ?string $indexMap = null): string
    {
        // The header is 24 bytes long: the version, the store and three maps.
        return pack('N', 0x00010000)
            . pack('N', 24 + strlen($indexMap ?? ''))
            . pack('N', $indexMap === null ? 0 : 24)
            . pack('N3', 0, 0, 0)
            . ($indexMap ?? '')
            . $store;
    }

    /**
     * An `MVAR` table: how much the location changes the metrics, from the delta set each one names.
     *
     * @param list<array{0:string, 1:int, 2:int}> $records the tag of a metric with the outer and the inner index of its delta set
     */
    public static function metricVariations(array $records, string $store): string
    {
        $table = pack('N', 0x00010000) . pack('n3', 0, 8, count($records)) . pack('n', 12 + (8 * count($records)));

        foreach ($records as [$tag, $outer, $inner]) {
            $table .= $tag . pack('n2', $outer, $inner);
        }

        return $table . $store;
    }

    /**
     * A `gvar` table: the tuples of each glyph by its id, in the order given. A tuple names its peak in 2.14,
     * the points it moves (all when it names none), and how far it moves each of them. The table names as
     * many glyphs as the font has; a glyph without tuples takes no data.
     *
     * @param list<list<int>> $sharedTuples the peaks that tuples can share
     * @param array<int, list<array{peak?:list<int>, shared?:int, start?:list<int>, end?:list<int>, points?:list<int>, x:list<int>, y:list<int>}>> $glyphs their tuples, by glyph id
     */
    public static function glyphVariations(int $axisCount, array $sharedTuples, array $glyphs, int $glyphCount): string
    {
        $shared = implode('', array_map(static fn (array $tuple): string => pack('n*', ...$tuple), $sharedTuples));
        // The data of the glyphs is counted from its own start, which the header names.
        $cursor = 0;
        $offsets = [];
        $data = '';

        for ($glyphId = 0; $glyphId < $glyphCount; $glyphId++) {
            $offsets[] = $cursor >> 1;
            $body = self::glyphVariationData($axisCount, $glyphs[$glyphId] ?? []);
            $cursor += strlen($body);
            $data .= $body;
        }

        $offsets[] = $cursor >> 1;
        $offsetsLength = 2 * ($glyphCount + 1);

        // The header names the shared tuples, the glyphs, the length of the offsets and the data behind them.
        return pack('Nn2Nn2N', 0x00010000, $axisCount, count($sharedTuples), 20 + $offsetsLength, $glyphCount, 0, 20 + $offsetsLength + strlen($shared))
            . pack('n*', ...$offsets)
            . $shared
            . $data;
    }

    /**
     * The tuples of one glyph. A tuple that shares the peak of another names it by its index among the shared
     * peaks; the first tuple carries the numbers of the points that all the tuples of the glyph move when
     * they name any.
     *
     * @param list<array{peak?:list<int>, shared?:int, start?:list<int>, end?:list<int>, points?:list<int>, x:list<int>, y:list<int>}> $tuples
     */
    public static function glyphVariationData(int $axisCount, array $tuples): string
    {
        if ($tuples === []) {
            return '';
        }

        $headers = '';
        $bodies = '';
        $shared = isset($tuples[0]['points']) ? self::pointNumbers($tuples[0]['points']) : '';

        foreach ($tuples as $index => $tuple) {
            $embedded = !isset($tuple['shared']);
            $intermediate = isset($tuple['start']);
            $own = $index > 0 && isset($tuple['points']);
            $body = ($own ? self::pointNumbers($tuple['points']) : '') . self::deltas($tuple['x']) . self::deltas($tuple['y']);
            $headers .= pack('n2', strlen($body), ($embedded ? 0x8000 : 0) | ($intermediate ? 0x4000 : 0) | ($own ? 0x2000 : 0) | ($tuple['shared'] ?? 0))
                . ($embedded ? pack('n*', ...($tuple['peak'] ?? [])) : '')
                . ($intermediate ? pack('n*', ...$tuple['start'], ...($tuple['end'] ?? [])) : '');
            $bodies .= $body;
        }

        // Behind the two fields of the header come the headers of the tuples, the point numbers that the glyph
        // shares out, and the data of the tuples, which the second field points at.
        return pack('n', count($tuples) | ($shared === '' ? 0 : 0x8000))
            . pack('n', 4 + strlen($headers))
            . $headers
            . $shared
            . $bodies;
    }

    /**
     * A simple glyph of points on the curve: the number of the last point of each contour, and the points by
     * their coordinates. Each coordinate takes two bytes, which keeps the data easy to see.
     *
     * @param list<int> $contourEnds
     * @param list<array{0:int, 1:int}> $points
     */
    public static function simpleGlyph(array $contourEnds, array $points): string
    {
        $xs = array_map(static fn (array $point): int => $point[0], $points);
        $ys = array_map(static fn (array $point): int => $point[1], $points);
        $bounds = [min($xs ?: [0]), min($ys ?: [0]), max($xs ?: [0]), max($ys ?: [0])];
        $glyph = pack('n', count($contourEnds))
            . pack('n4', ...$bounds)
            . pack('n*', ...$contourEnds)
            . pack('n', 0);
        $previous = [0, 0];
        $deltas = [];

        foreach ($points as $point) {
            $deltas[] = [$point[0] - $previous[0], $point[1] - $previous[1]];
            $previous = $point;
        }

        // The flags of all the points come first, then their horizontal and their vertical distances.
        return $glyph
            . str_repeat(pack('C', 0x0001), count($points))
            . pack('n*', ...array_column($deltas, 0))
            . pack('n*', ...array_column($deltas, 1));
    }

    /**
     * A composite glyph: its components by glyph id, each moved by a distance in font units.
     *
     * @param list<array{0:int, 1:int, 2:int}> $components glyph id, horizontal and vertical distance
     */
    public static function compositeGlyph(array $components): string
    {
        $glyph = pack('n', 0xFFFF) . pack('n4', 0, 0, 1000, 800);

        foreach ($components as $index => [$glyphId, $dx, $dy]) {
            $glyph .= pack('n3', 0x0003 | ($index < count($components) - 1 ? 0x0020 : 0), $glyphId, $dx) . pack('n', $dy);
        }

        return $glyph;
    }

    /**
     * A `GDEF` table of version 1.3 with the variation store that the variation indexes of a GPOS table point
     * into.
     */
    public static function glyphDefinitionWithStore(?string $glyphClasses, string $store): string
    {
        // Behind the version follow five offsets of two bytes, then the one of four bytes to the store.
        return pack('N', 0x00010003)
            . pack('n', $glyphClasses === null ? 0 : 18)
            . pack('n4', 0, 0, 0, 0)
            . pack('N', 18 + strlen($glyphClasses ?? ''))
            . ($glyphClasses ?? '')
            . $store;
    }

    /**
     * The device table of a variation index: the outer and the inner index of a delta set, behind which the
     * format stands.
     *
     * It is placed behind the table that holds the value record, whose offset names it.
     */
    public static function variationIndex(int $outer, int $inner): string
    {
        return pack('n3', $outer, $inner, 0x8000);
    }

    /**
     * A condition of format 1: an axis lies in a range of 2.14 coordinates.
     */
    public static function rangeCondition(int $axisIndex, int $minimum, int $maximum): string
    {
        return pack('n4', 1, $axisIndex, $minimum, $maximum);
    }

    /**
     * A condition of format 2: a value stands above zero, which the delta set of the variation store of the
     * `GDEF` table moves; the index 0xFFFFFFFF leaves the value as it is.
     */
    public static function valueCondition(int $default, int $outer = 0xFFFF, int $inner = 0xFFFF): string
    {
        return pack('nnN', 2, $default, ($outer << 16) | $inner);
    }

    /**
     * A condition of format 3 that holds where every one of the conditions holds.
     *
     * @param list<string> $conditions
     */
    public static function andCondition(array $conditions): string
    {
        return self::booleanCondition(3, $conditions);
    }

    /**
     * A condition of format 4 that holds where any one of the conditions holds.
     *
     * @param list<string> $conditions
     */
    public static function orCondition(array $conditions): string
    {
        return self::booleanCondition(4, $conditions);
    }

    /**
     * A condition of format 5 that holds where another one does not.
     */
    public static function negateCondition(string $condition): string
    {
        // The format and the offset of three bytes take five, behind which the condition follows.
        return pack('n', 5) . substr(pack('N', 5), 1) . $condition;
    }

    /**
     * The feature variations of a GSUB or GPOS table: the records that put other features in place of the
     * listed ones wherever their conditions hold, the first record that holds being the one that counts;
     * and, in version 1.1, the records that give a feature other lookups wherever their conditions hold.
     *
     * @param list<array{conditions?:list<string>, features?:list<array{0:int, 1:null|list<int>}>}> $records the conditions of a record (all of which must hold; none hold always) and the features it puts in place of the listed ones by index, with the lookups of each; a feature without lookups is null
     * @param list<array{0:int, 1:null|array{flags:int, conditions:list<array{0:null|string, 1:list<int>}>}}> $lookupVariations the index of a feature and the table that gives it lookups: whether it keeps its own (bit 0 of the flags) and the conditions with the lookups they add; a condition of null holds always, a table of null leaves the feature without lookups
     */
    public static function featureVariations(array $records, array $lookupVariations = []): string
    {
        $minor = $lookupVariations === [] ? 0 : 1;
        $headerSize = 8 + (8 * count($records)) + ($lookupVariations === [] ? 0 : 4 + (6 * count($lookupVariations)));
        $header = pack('nnN', 1, $minor, count($records));
        $bodies = '';

        foreach ($records as $record) {
            $conditions = $record['conditions'] ?? [];
            $conditionSet = pack('n', count($conditions));
            $offset = 2 + (4 * count($conditions));

            foreach ($conditions as $condition) {
                $conditionSet .= pack('N', $offset);
                $offset += strlen($condition);
            }

            $conditionSet .= implode('', $conditions);

            $substitution = '';

            if (isset($record['features'])) {
                $features = $record['features'];
                $substitution = pack('Nn', 0x00010000, count($features));
                $offset = 6 + (6 * count($features));

                foreach ($features as [$featureIndex, $lookups]) {
                    $substitution .= pack('nN', $featureIndex, $lookups === null ? 0 : $offset);
                    $offset += $lookups === null ? 0 : 4 + (2 * count($lookups));
                }

                foreach ($features as [, $lookups]) {
                    if ($lookups !== null) {
                        $substitution .= pack('n2', 0, count($lookups)) . pack('n*', ...$lookups);
                    }
                }
            }

            $header .= pack(
                'N2',
                $conditions === [] ? 0 : $headerSize + strlen($bodies),
                $substitution === '' ? 0 : $headerSize + strlen($bodies) + strlen($conditionSet)
            );
            $bodies .= $conditionSet . $substitution;
        }

        if ($lookupVariations !== []) {
            $header .= pack('N', count($lookupVariations));
            $tables = '';

            foreach ($lookupVariations as [$featureIndex, $table]) {
                $header .= pack('nN', $featureIndex, $table === null ? 0 : $headerSize + strlen($bodies) + strlen($tables));

                if ($table === null) {
                    continue;
                }

                $body = '';
                $offset = 10 + (8 * count($table['conditions']));

                foreach ($table['conditions'] as [$condition, $lookups]) {
                    $body .= pack('N2', $condition === null ? 0 : $offset, $offset + strlen($condition ?? ''));
                    $offset += strlen($condition ?? '') + 2 + (2 * count($lookups));
                }

                foreach ($table['conditions'] as [$condition, $lookups]) {
                    $body .= ($condition ?? '') . pack('n', count($lookups)) . pack('n*', ...$lookups);
                }

                $tables .= pack('NnN', 0x00010000, $table['flags'], count($table['conditions'])) . $body;
            }

            $bodies .= $tables;
        }

        return $header . $bodies;
    }

    /**
     * A GSUB or GPOS table of version 1.1, with its feature variations: the table of version 1.0, whose
     * three lists move behind the offset of the variations, and the variations themselves.
     */
    public static function withFeatureVariations(string $layoutTable, string $featureVariations): string
    {
        return self::withFeatureVariationsAt($layoutTable, strlen($layoutTable) + 4) . $featureVariations;
    }

    /**
     * A GSUB or GPOS table of version 1.1 whose offset to the feature variations is the given one, counted
     * from the start of the table; the variations are not part of it.
     */
    public static function withFeatureVariationsAt(string $layoutTable, int $offset): string
    {
        $lists = unpack('n3', substr($layoutTable, 4, 6));

        if ($lists === false || count($lists) !== 3) {
            throw new LogicException('The lists of the layout table cannot be read.');
        }

        [$scripts, $features, $lookups] = array_map(static fn (mixed $offset): int => is_int($offset) ? $offset : 0, array_values($lists));

        return pack('Nn3N', 0x00010001, $scripts + 4, $features + 4, $lookups + 4, $offset)
            . substr($layoutTable, 10);
    }

    private static function fixed(float $value): int
    {
        return (int) round($value * self::FIXED_ONE);
    }

    /**
     * The numbers of points as their differences from the one before, the first from zero; the count and the
     * control byte of the run each take one byte, every difference two.
     *
     * @param list<int> $points
     */
    private static function pointNumbers(array $points): string
    {
        $table = chr(count($points) & 0xFF) . chr((0x80 | (count($points) - 1)) & 0xFF);
        $previous = 0;

        foreach ($points as $point) {
            $table .= pack('n', $point - $previous);
            $previous = $point;
        }

        return $table;
    }

    /**
     * How far a tuple moves the points it names in one direction, as words behind a control byte that counts
     * them. Points without any movement name a run of zeros.
     *
     * @param list<int> $deltas
     */
    private static function deltas(array $deltas): string
    {
        if ($deltas === []) {
            return '';
        }

        $still = array_reduce($deltas, static fn (bool $still, int $delta): bool => $still && $delta === 0, true);

        if ($still) {
            return chr((0x80 | (count($deltas) - 1)) & 0xFF);
        }

        return chr((0x40 | (count($deltas) - 1)) & 0xFF) . pack('n*', ...array_map(static fn (int $delta): int => $delta & 0xFFFF, $deltas));
    }

    /**
     * @param list<string> $conditions
     */
    private static function booleanCondition(int $format, array $conditions): string
    {
        $table = pack('nC', $format, count($conditions));
        $offset = 3 + (3 * count($conditions));

        foreach ($conditions as $condition) {
            $table .= substr(pack('N', $offset), 1);
            $offset += strlen($condition);
        }

        return $table . implode('', $conditions);
    }
}
