<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

/**
 * An item variation store at the location of an instance: how much each of its regions applies there, and
 * from that the delta of every delta set.
 *
 * A browser gives a variable font to two engines, which compute with different numbers: its shaper sums the
 * deltas of glyph positioning in single-precision floats from coordinates in 2.14; its rasterizer sums the
 * deltas of advances, metrics and outlines in 16.16 fixed-point numbers from coordinates in 16.16. Both are
 * computed here as they compute, each with the coordinates that engine holds.
 */
final class EvaluatedVariationStore
{
    /** @var null|list<float> the share of each region, as the shaper computes it */
    private ?array $shapingScalars = null;

    /** @var null|list<int> the share of each region in 16.16, as the rasterizer computes it */
    private ?array $rasterizingScalars = null;

    public function __construct(
        private readonly ItemVariationStore $store,
        private readonly VariationLocation $location
    ) {}

    /**
     * The delta of a delta set in font units, with fractions, as the shaper sums it: each share times its
     * delta, added up in single precision.
     */
    public function shapingDelta(int $outer, int $inner): float
    {
        $delta = 0.0;

        foreach ($this->entries($outer, $inner) as [$region, $value]) {
            $scalar = $this->shapingScalars[$region] ?? 0.0;

            if ($scalar !== 0.0) {
                $delta = Float32::add($delta, Float32::mul($scalar, (float) $value));
            }
        }

        return $delta;
    }

    /**
     * The delta of a delta set as a condition of the feature variations reads it: the same shares and deltas,
     * added up without loss in wider numbers.
     */
    public function conditionDelta(int $outer, int $inner): float
    {
        $delta = 0.0;

        foreach ($this->entries($outer, $inner) as [$region, $value]) {
            $delta += ($this->shapingScalars[$region] ?? 0.0) * $value;
        }

        return $delta;
    }

    /**
     * The delta of a delta set in whole font units, as the rasterizer rounds it: to the nearest one, half of
     * it up.
     */
    public function rasterizingDelta(int $outer, int $inner): int
    {
        $sum = 0;

        foreach ($this->entries($outer, $inner) as [$region, $value]) {
            $scalar = $this->rasterizingScalars[$region] ?? 0;

            if ($scalar !== 0) {
                $sum += $value * $scalar;
            }
        }

        return Fixed16::toInt($sum);
    }

    /**
     * The regions of a delta set and the delta each of them gives, in the order the row of the set names them.
     *
     * @return list<array{0:int, 1:int}>
     */
    private function entries(int $outer, int $inner): array
    {
        $dataSet = $this->store->dataSet($outer);
        $regionIndexes = $dataSet['regionIndexes'] ?? [];

        if ($dataSet === null || $inner >= $dataSet['itemCount'] || $regionIndexes === []) {
            return [];
        }

        // A row starts with as many word deltas as it has regions; the rest are one byte long. A long word
        // makes both twice as long.
        $reader = $this->store->reader();
        $this->shapingScalars ??= $this->shapingScalars();
        $this->rasterizingScalars ??= $this->rasterizingScalars();
        $long = $dataSet['longWords'];
        $cursor = $dataSet['deltas'] + $inner * (($dataSet['wordCount'] + count($regionIndexes)) * ($long ? 2 : 1));
        $entries = [];

        foreach ($regionIndexes as $position => $region) {
            if ($position < $dataSet['wordCount']) {
                $entries[] = [$region, $long ? $reader->int32($cursor) : $reader->int16($cursor)];
                $cursor += $long ? 4 : 2;
            } else {
                $entries[] = [$region, $long ? $reader->int16($cursor) : $reader->int8($cursor)];
                $cursor += $long ? 2 : 1;
            }
        }

        return $entries;
    }

    /**
     * @return list<float>
     */
    private function shapingScalars(): array
    {
        $coordinates = $this->location->coordinates;
        $scalars = [];

        foreach ($this->store->regions() as $axes) {
            $scalar = 1.0;

            for ($axis = 0, $count = intdiv(count($axes), 3); $axis < $count; $axis++) {
                $factor = self::shapingFactor(
                    $axes[$axis * 3],
                    $axes[$axis * 3 + 1],
                    $axes[$axis * 3 + 2],
                    $coordinates[$axis] ?? 0
                );

                if ($factor === 0.0) {
                    $scalar = 0.0;
                    break;
                }

                $scalar = Float32::mul($scalar, $factor);
            }

            $scalars[] = $scalar;
        }

        return $scalars;
    }

    /**
     * How much one axis of a region applies to a coordinate, as the shaper computes it: fully at the peak and
     * for an axis the region does not vary; not at or beyond its start and end; in between along a straight
     * line. A region whose start, peak and end contradict each other applies fully.
     */
    private static function shapingFactor(int $start, int $peak, int $end, int $coordinate): float
    {
        if ($peak === 0 || $coordinate === $peak) {
            return 1.0;
        }

        if ($coordinate === 0) {
            return 0.0;
        }

        if ($start > $peak || $peak > $end || ($start < 0 && $end > 0)) {
            return 1.0;
        }

        if ($coordinate <= $start || $end <= $coordinate) {
            return 0.0;
        }

        return $coordinate < $peak
            ? Float32::div((float) ($coordinate - $start), (float) ($peak - $start))
            : Float32::div((float) ($end - $coordinate), (float) ($end - $peak));
    }

    /**
     * @return list<int>
     */
    private function rasterizingScalars(): array
    {
        $coordinates = $this->location->fixedCoordinates;
        $scalars = [];

        foreach ($this->store->regions() as $axes) {
            $scalar = 0x10000;

            for ($axis = 0, $count = intdiv(count($axes), 3); $axis < $count; $axis++) {
                // The rasterizer holds the coordinates of a region in 16.16, as the location.
                $start = $axes[$axis * 3] << 2;
                $peak = $axes[$axis * 3 + 1] << 2;
                $end = $axes[$axis * 3 + 2] << 2;
                $coordinate = $coordinates[$axis] ?? 0;

                if ($peak === $coordinate || $peak === 0) {
                    continue;
                }

                if ($coordinate <= $start || $coordinate >= $end) {
                    $scalar = 0;
                    break;
                }

                $scalar = $coordinate < $peak
                    ? Fixed16::mulDiv($scalar, $coordinate - $start, $peak - $start)
                    : Fixed16::mulDiv($scalar, $end - $coordinate, $end - $peak);
            }

            $scalars[] = $scalar;
        }

        return $scalars;
    }
}
