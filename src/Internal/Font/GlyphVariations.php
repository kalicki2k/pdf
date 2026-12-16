<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * The `gvar` table of a variable font, which moves the points of every glyph. Its deltas are summed for the
 * location of an instance as the rasterizer of a browser sums them: in 16.16 fixed-point numbers.
 *
 * @see https://learn.microsoft.com/en-us/typography/opentype/spec/gvar
 */
final class GlyphVariations
{
    private const int FLAG_LONG_OFFSETS = 0x0001;
    private const int TUPLES_SHARE_POINT_NUMBERS = 0x8000;
    private const int TUPLE_COUNT_MASK = 0x0FFF;
    private const int FLAG_EMBEDDED_PEAK = 0x8000;
    private const int FLAG_INTERMEDIATE_REGION = 0x4000;
    private const int FLAG_PRIVATE_POINT_NUMBERS = 0x2000;
    private const int SHARED_TUPLE_INDEX_MASK = 0x0FFF;

    private const int POINTS_ARE_WORDS = 0x80;
    private const int POINT_RUN_COUNT_MASK = 0x7F;

    /** @var list<int> the start of the variation data of each glyph, and the end behind the last one */
    private array $glyphOffsets = [];

    private int $sharedTupleCount = 0;
    private int $sharedTuplesOffset = 0;

    /** @var array<int, list<int>> the peak coordinate of each axis of a shared tuple, in 16.16, by index */
    private array $sharedTuples = [];

    /** @var array<int, int> how much a shared tuple applies at the location, in 16.16, by index */
    private array $sharedScalars = [];

    private function __construct(
        private readonly OpenTypeReader $reader,
        private readonly VariationLocation $location,
        private readonly int $axisCount
    ) {}

    /**
     * Null when the font has no `gvar` table, or one that does not belong to its glyphs.
     */
    public static function load(OpenTypeReader $reader, VariationLocation $location, int $axisCount, int $numGlyphs): ?self
    {
        $gvar = $reader->table('gvar');

        if ($gvar === null) {
            return null;
        }

        try {
            $offset = $gvar['offset'];
            $reader->assertRoom($offset, 20);

            if ($reader->uint32($offset) !== 0x00010000 || $reader->uint16($offset + 4) !== $axisCount) {
                return null;
            }

            // Behind the 20 bytes of the header follow the offsets of the variation data of every glyph, one
            // more than glyphs, which mark the end behind the last one.
            $variations = new self($reader, $location, $axisCount);
            $variations->sharedTupleCount = min($reader->uint16($offset + 6), self::SHARED_TUPLE_INDEX_MASK + 1);
            $variations->sharedTuplesOffset = $offset + $reader->uint32($offset + 8);
            $glyphCount = $reader->uint16($offset + 12);
            $longOffsets = ($reader->uint16($offset + 14) & self::FLAG_LONG_OFFSETS) !== 0;
            $dataOffset = $offset + $reader->uint32($offset + 16);

            if ($glyphCount !== $numGlyphs) {
                return null;
            }

            $reader->assertRoom($offset + 20, ($glyphCount + 1) * ($longOffsets ? 4 : 2));

            for ($index = 0; $index <= $glyphCount; $index++) {
                $entry = $offset + 20 + ($index * ($longOffsets ? 4 : 2));
                $variations->glyphOffsets[] = $dataOffset + ($longOffsets ? $reader->uint32($entry) : $reader->uint16($entry) * 2);
            }
        } catch (InvalidFontException) {
            return null;
        }

        return $variations;
    }

    public function hasData(int $glyphId): bool
    {
        return $this->glyphOffsets[$glyphId] < ($this->glyphOffsets[$glyphId + 1] ?? 0);
    }

    /**
     * How much the location moves every point of a glyph, and behind them the four phantom points of the
     * glyph, which stand for its advance. The contours tell which points lie next to each other: a point
     * without a delta of its own is moved like the points around it. A composite glyph has one contour per
     * component, so that none of them moves like another.
     *
     * @param list<int> $xs the points of the glyph and four phantom points behind them, x in font units
     * @param list<int> $ys the same, y
     * @param list<int> $contourEnds the index of the last point of each contour
     *
     * @return null|array{0: array<int, int>, 1: array<int, int>} the movement in 16.16, or null when the data of the glyph is broken
     */
    public function pointDeltas(int $glyphId, array $xs, array $ys, array $contourEnds): ?array
    {
        $start = $this->glyphOffsets[$glyphId];
        $end = $this->glyphOffsets[$glyphId + 1];
        $pointCount = count($xs);
        $deltasX = array_fill(0, $pointCount, 0);
        $deltasY = array_fill(0, $pointCount, 0);

        if ($start >= $end) {
            return [$deltasX, $deltasY];
        }

        // Everything that belongs to the glyph lies between the two offsets; nothing beyond counts.
        $reader = $this->reader->within(0, $end);

        try {
            $tupleCountField = $reader->uint16($start);
            $tupleCount = $tupleCountField & self::TUPLE_COUNT_MASK;
            $dataOffset = $start + $reader->uint16($start + 2);
            $header = $start + 4;

            // A tuple without point numbers of its own moves the points that the glyph shares out; where there
            // are none of those either, it moves every point.
            $sharedPoints = true;

            if (($tupleCountField & self::TUPLES_SHARE_POINT_NUMBERS) !== 0) {
                $sharedPoints = $this->readPointNumbers($reader, $dataOffset);
            }

            // The points as the rasterizer holds them while it interpolates: in 16.16.
            $orgX = array_map(static fn (int $x): int => $x << 16, $xs);
            $orgY = array_map(static fn (int $y): int => $y << 16, $ys);

            for ($tuple = 0; $tuple < $tupleCount; $tuple++) {
                $tupleDataSize = $reader->uint16($header);
                $tupleIndex = $reader->uint16($header + 2);
                $header += 4;
                $scalar = $this->scalarOf($reader, $tupleIndex, $header);

                if (($tupleIndex & self::FLAG_EMBEDDED_PEAK) !== 0) {
                    $header += 2 * $this->axisCount;
                }

                if (($tupleIndex & self::FLAG_INTERMEDIATE_REGION) !== 0) {
                    $header += 4 * $this->axisCount;
                }

                $dataOffset += $tupleDataSize;

                if ($scalar === 0) {
                    continue;
                }

                $cursor = $dataOffset - $tupleDataSize;
                $points = ($tupleIndex & self::FLAG_PRIVATE_POINT_NUMBERS) !== 0
                    ? $this->readPointNumbers($reader, $cursor)
                    : $sharedPoints;

                // Behind the point numbers come the deltas of exactly those points, first all of x, then all of y.
                $deltaCount = $points === true ? $pointCount : count($points);
                $deltasXOfTuple = $this->readDeltas($reader, $cursor, $deltaCount);
                $deltasYOfTuple = $this->readDeltas($reader, $cursor, $deltaCount);

                if ($points === true) {
                    for ($point = 0; $point < $pointCount; $point++) {
                        $deltasX[$point] += Fixed16::mulFix($deltasXOfTuple[$point], $scalar);
                        $deltasY[$point] += Fixed16::mulFix($deltasYOfTuple[$point], $scalar);
                    }

                    continue;
                }

                $outX = $orgX;
                $outY = $orgY;
                $hasDelta = [];

                foreach ($points as $position => $point) {
                    if ($point >= $pointCount) {
                        continue;
                    }

                    $hasDelta[$point] = true;
                    $outX[$point] += Fixed16::mulFix($deltasXOfTuple[$position], $scalar);
                    $outY[$point] += Fixed16::mulFix($deltasYOfTuple[$position], $scalar);
                }

                self::interpolate($contourEnds, $outX, $outY, $orgX, $orgY, $hasDelta);

                for ($point = 0; $point < $pointCount; $point++) {
                    $deltasX[$point] += $outX[$point] - $orgX[$point];
                    $deltasY[$point] += $outY[$point] - $orgY[$point];
                }
            }
        } catch (InvalidFontException) {
            return null;
        }

        return [$deltasX, $deltasY];
    }

    /**
     * How much a tuple applies at the location: fully at its peak, along a straight line down to its start
     * and end, and not at all beyond them.
     *
     * @throws InvalidFontException
     */
    private function scalarOf(OpenTypeReader $reader, int $tupleIndex, int $header): int
    {
        $shared = ($tupleIndex & self::SHARED_TUPLE_INDEX_MASK) < $this->sharedTupleCount
            && ($tupleIndex & (self::FLAG_EMBEDDED_PEAK | self::FLAG_INTERMEDIATE_REGION)) === 0;

        if ($shared && isset($this->sharedScalars[$tupleIndex & self::SHARED_TUPLE_INDEX_MASK])) {
            return $this->sharedScalars[$tupleIndex & self::SHARED_TUPLE_INDEX_MASK];
        }

        // Behind the header of a tuple follow, as far as it has them: its peak, then the start and the end of
        // its intermediate region, each the coordinate of every axis.
        $cursor = $header;

        if (($tupleIndex & self::FLAG_EMBEDDED_PEAK) !== 0) {
            $peak = [];

            for ($axis = 0; $axis < $this->axisCount; $axis++) {
                $peak[] = $reader->int16($cursor + ($axis * 2)) << 2;
            }

            $cursor += 2 * $this->axisCount;
        } else {
            $index = $tupleIndex & self::SHARED_TUPLE_INDEX_MASK;

            if ($index >= $this->sharedTupleCount) {
                throw new InvalidFontException('A glyph variation names a shared tuple that the gvar table does not have.');
            }

            $peak = $this->sharedTuples[$index] ??= $this->readSharedTuple($index);
        }

        $start = null;
        $end = null;

        if (($tupleIndex & self::FLAG_INTERMEDIATE_REGION) !== 0) {
            $start = [];
            $end = [];

            for ($axis = 0; $axis < $this->axisCount; $axis++) {
                $start[] = $reader->int16($cursor + ($axis * 2)) << 2;
                $end[] = $reader->int16($cursor + (2 * $this->axisCount) + ($axis * 2)) << 2;
            }
        }

        $scalar = self::tupleScalar($peak, $start, $end, $this->location->fixedCoordinates);

        if ($shared) {
            $this->sharedScalars[$tupleIndex & self::SHARED_TUPLE_INDEX_MASK] = $scalar;
        }

        return $scalar;
    }

    /**
     * @return list<int>
     */
    private function readSharedTuple(int $index): array
    {
        $peak = [];

        for ($axis = 0; $axis < $this->axisCount; $axis++) {
            $peak[] = $this->reader->int16($this->sharedTuplesOffset + (($index * $this->axisCount) + $axis) * 2) << 2;
        }

        return $peak;
    }

    /**
     * @param list<int> $peak the peak coordinate of each axis, in 16.16
     * @param null|list<int> $start for a tuple of an intermediate region, where it starts on each axis
     * @param null|list<int> $end and where it ends
     * @param list<int> $coordinates the location on each axis, in 16.16
     */
    private static function tupleScalar(array $peak, ?array $start, ?array $end, array $coordinates): int
    {
        $scalar = 0x10000;

        foreach ($peak as $axis => $peakCoordinate) {
            // An axis the tuple does not vary takes no part in how much it applies.
            if ($peakCoordinate === 0) {
                continue;
            }

            $coordinate = $coordinates[$axis] ?? 0;

            if ($coordinate === 0) {
                return 0;
            }

            if ($peakCoordinate === $coordinate) {
                continue;
            }

            if ($start === null) {
                // The region of the tuple runs from the peak to the opposite end of the axis.
                if (($peakCoordinate > $coordinate && $coordinate > 0) || ($peakCoordinate < $coordinate && $coordinate < 0)) {
                    $scalar = Fixed16::mulDiv($scalar, $coordinate, $peakCoordinate);
                } else {
                    return 0;
                }
            } else {
                $startAt = $start[$axis] ?? 0;
                $endAt = $end[$axis] ?? 0;

                if ($coordinate <= $startAt || $coordinate >= $endAt) {
                    return 0;
                }

                $scalar = $coordinate < $peakCoordinate
                    ? Fixed16::mulDiv($scalar, $coordinate - $startAt, $peakCoordinate - $startAt)
                    : Fixed16::mulDiv($scalar, $endAt - $coordinate, $endAt - $peakCoordinate);
            }
        }

        return $scalar;
    }

    /**
     * The numbers of the points a tuple moves, as a count of points is packed in front of its deltas.
     *
     * True when the tuple moves every point.
     *
     * @throws InvalidFontException
     *
     * @return true|list<int>
     */
    private function readPointNumbers(OpenTypeReader $reader, int &$cursor): bool|array
    {
        $count = $reader->uint8($cursor++);

        if ($count === 0) {
            return true;
        }

        if (($count & self::POINTS_ARE_WORDS) !== 0) {
            $count = (($count & self::POINT_RUN_COUNT_MASK) << 8) | $reader->uint8($cursor++);
        }

        // Each run gives the length of its steps and whether they are a byte or two long.
        $points = [];
        $point = 0;

        while (count($points) < $count) {
            $run = $reader->uint8($cursor++);
            $length = min(($run & self::POINT_RUN_COUNT_MASK) + 1, $count - count($points));

            if (($run & self::POINTS_ARE_WORDS) !== 0) {
                for ($step = 0; $step < $length; $step++, $cursor += 2) {
                    $point = ($point + $reader->uint16($cursor)) & 0xFFFF;
                    $points[] = $point;
                }
            } else {
                for ($step = 0; $step < $length; $step++) {
                    $point = ($point + $reader->uint8($cursor++)) & 0xFFFF;
                    $points[] = $point;
                }
            }
        }

        return $points;
    }

    /**
     * Deltas as they are packed in runs: a control byte counts how many follow and how long each is, and
     * stands itself for a run without any movement. They come out in font units as 16.16 numbers, in which
     * the rasterizer works.
     *
     * @return list<int>
     *
     * @throws InvalidFontException
     */
    private function readDeltas(OpenTypeReader $reader, int &$cursor, int $count): array
    {
        $deltas = [];

        while (count($deltas) < $count) {
            $control = $reader->uint8($cursor++);

            if (($control & 0x80) !== 0) {
                $zeros = min(($control & 0x7F) + 1, $count - count($deltas));
                $deltas = [...$deltas, ...array_fill(0, $zeros, 0)];
            } elseif (($control & 0x40) !== 0) {
                $length = min(($control & 0x3F) + 1, $count - count($deltas));

                for ($position = 0; $position < $length; $position++, $cursor += 2) {
                    $deltas[] = $reader->int16($cursor) << 16;
                }
            } else {
                $length = min($control + 1, $count - count($deltas));

                for ($position = 0; $position < $length; $position++) {
                    $deltas[] = $reader->int8($cursor++) << 16;
                }
            }
        }

        return $deltas;
    }

    /**
     * Moves the points of each contour that the tuple does not name like the named points around them, as
     * the `IUP` instruction of a font interpolates its points.
     *
     * @param list<int> $contourEnds
     * @param array<int, int> $outX in 16.16, in and out
     * @param array<int, int> $outY in 16.16, in and out
     * @param list<int> $orgX in 16.16
     * @param list<int> $orgY in 16.16
     * @param array<int, true> $hasDelta
     */
    private static function interpolate(array $contourEnds, array &$outX, array &$outY, array $orgX, array $orgY, array $hasDelta): void
    {
        $point = 0;

        foreach ($contourEnds as $endPoint) {
            $firstPoint = $point;

            while ($point <= $endPoint && !isset($hasDelta[$point])) {
                $point++;
            }

            if ($point > $endPoint) {
                continue;
            }

            $firstDelta = $point;
            $currentDelta = $point;
            $point++;

            while ($point <= $endPoint) {
                if (isset($hasDelta[$point])) {
                    self::interpolateRange($currentDelta + 1, $point - 1, $currentDelta, $point, $outX, $outY, $orgX, $orgY);
                    $currentDelta = $point;
                }

                $point++;
            }

            // A contour with a single named point takes its movement as a whole; one with several takes it
            // from the nearest around the gap that closes the contour.
            if ($currentDelta === $firstDelta) {
                self::shiftRange($firstPoint, $endPoint, $currentDelta, $outX, $outY, $orgX, $orgY);
            } else {
                self::interpolateRange($currentDelta + 1, $endPoint, $currentDelta, $firstDelta, $outX, $outY, $orgX, $orgY);
                self::interpolateRange($firstPoint, $firstDelta - 1, $currentDelta, $firstDelta, $outX, $outY, $orgX, $orgY);
            }
        }
    }

    /**
     * @param array<int, int> $outX in 16.16, in and out
     * @param array<int, int> $outY in 16.16, in and out
     * @param array<int, int> $orgX in 16.16
     * @param list<int> $orgY in 16.16
     */
    private static function interpolateRange(int $from, int $to, int $reference1, int $reference2, array &$outX, array &$outY, array $orgX, array $orgY): void
    {
        if ($from > $to) {
            return;
        }

        foreach (['X', 'Y'] as $axis) {
            $org = $axis === 'X' ? $orgX : $orgY;
            $first = $reference1;
            $second = $reference2;

            if ($org[$first] > $org[$second]) {
                [$first, $second] = [$second, $first];
            }

            $in1 = $org[$first];
            $in2 = $org[$second];
            $out = $axis === 'X' ? $outX : $outY;
            $out1 = $out[$first];
            $out2 = $out[$second];

            // Two references at one place move everything between them like the first one.
            if ($in1 === $in2 && $out1 !== $out2) {
                continue;
            }

            $scale = $in1 !== $in2 ? Fixed16::divFix($out2 - $out1, $in2 - $in1) : 0;

            for ($point = $from; $point <= $to; $point++) {
                $place = $org[$point];

                if ($place <= $in1) {
                    $out[$point] = $place + ($out1 - $in1);
                } elseif ($place >= $in2) {
                    $out[$point] = $place + ($out2 - $in2);
                } else {
                    $out[$point] = $out1 + Fixed16::mulFix($place - $in1, $scale);
                }
            }

            if ($axis === 'X') {
                $outX = $out;
            } else {
                $outY = $out;
            }
        }
    }

    /**
     * @param array<int, int> $outX in 16.16, in and out
     * @param array<int, int> $outY in 16.16, in and out
     * @param array<int, int> $orgX in 16.16
     * @param list<int> $orgY in 16.16
     */
    private static function shiftRange(int $from, int $to, int $reference, array &$outX, array &$outY, array $orgX, array $orgY): void
    {
        $shiftX = $outX[$reference] - $orgX[$reference];
        $shiftY = $outY[$reference] - $orgY[$reference];

        if ($shiftX === 0 && $shiftY === 0) {
            return;
        }

        // The point the movement is taken from keeps it as it is.
        for ($point = $from; $point <= $to; $point++) {
            if ($point !== $reference) {
                $outX[$point] += $shiftX;
                $outY[$point] += $shiftY;
            }
        }
    }
}
