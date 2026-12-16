<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * The variation axes of a variable font from its `fvar` table, and the `avar` table that bends each axis
 * from its values into the coordinates the variation data works with.
 */
final class VariationAxes
{
    /** @var list<array{tag:string, minimum:int, default:int, maximum:int, hidden:bool}> in 16.16 */
    private array $axes = [];

    /** @var list<list<array{0:int, 1:int}>> for each axis the from and to of its segment map in 2.14; an axis without a map has none */
    private array $segmentMaps = [];

    private bool $shaperBendsAxes = false;
    private bool $rasterizerBendsAxes = false;
    private bool $hasFurtherBending = false;

    private ?ItemVariationStore $bendingStore = null;
    private ?DeltaSetIndexMap $bendingIndexMap = null;

    /**
     * @param list<array{tag:string, minimum:int, default:int, maximum:int, hidden:bool}> $axes in 16.16
     */
    private function __construct(array $axes)
    {
        $this->axes = $axes;
        $this->segmentMaps = array_fill(0, count($axes), []);
    }

    /**
     * Null when the font is not a variable font, or its axes cannot be read.
     */
    public static function load(OpenTypeReader $reader): ?self
    {
        $fvar = $reader->table('fvar');

        if ($fvar === null) {
            return null;
        }

        try {
            $offset = $fvar['offset'];
            $reader->assertRoom($offset, 16);

            if ($reader->uint16($offset) !== 1) {
                return null;
            }

            $axesOffset = $offset + $reader->uint16($offset + 4);
            $axisCount = $reader->uint16($offset + 8);
            $axisSize = max(20, $reader->uint16($offset + 10));
            $reader->assertRoom($axesOffset, $axisCount * $axisSize);
            $axes = [];

            for ($index = 0; $index < $axisCount; $index++) {
                $axisOffset = $axesOffset + ($index * $axisSize);
                $axes[] = [
                    'tag' => $reader->tag($axisOffset),
                    'minimum' => $reader->int32($axisOffset + 4),
                    'default' => $reader->int32($axisOffset + 8),
                    'maximum' => $reader->int32($axisOffset + 12),
                    'hidden' => ($reader->uint16($axisOffset + 16) & 0x0001) !== 0,
                ];
            }
        } catch (InvalidFontException) {
            return null;
        }

        if ($axes === []) {
            return null;
        }

        $instance = new self($axes);
        $instance->readAvar($reader);

        return $instance;
    }

    /**
     * The axes by tag, with the smallest, the default and the largest value of each in the units of the font,
     * and whether the font hides the axis from a user.
     *
     * @return array<string, array{minimum:float, default:float, maximum:float, hidden:bool}>
     */
    public function describe(): array
    {
        $described = [];

        foreach ($this->axes as $axis) {
            $described[$axis['tag']] = [
                'minimum' => (float) ($axis['minimum'] / 65536),
                'default' => (float) ($axis['default'] / 65536),
                'maximum' => (float) ($axis['maximum'] / 65536),
                'hidden' => $axis['hidden'],
            ];
        }

        return $described;
    }

    public function has(string $tag): bool
    {
        foreach ($this->axes as $axis) {
            if ($axis['tag'] === $tag) {
                return true;
            }
        }

        return false;
    }

    /**
     * The instance of the font at the given values, one per axis tag in the units of the font. An axis
     * without a value stands at its default; a value beyond the range of its axis is limited to it.
     *
     * @param array<string, float> $valuesByTag
     */
    public function locate(array $valuesByTag): VariationLocation
    {
        $shaping = [];
        $rasterizing = [];
        $values = [];
        $axisValues = [];

        foreach ($this->axes as $index => $axis) {
            // The default value is the one an engine holds: it is 32-bit floats all the way from here.
            $minimum = Float32::of($axis['minimum'] / 65536);
            $default = Float32::of($axis['default'] / 65536);
            $maximum = Float32::of($axis['maximum'] / 65536);
            $low = min($default, $minimum);
            $high = max($default, $maximum);
            $value = array_key_exists($axis['tag'], $valuesByTag)
                ? min(max(Float32::of((float) $valuesByTag[$axis['tag']]), $low), $high)
                : $default;

            $axisValues[$axis['tag']] = $value;

            if ($value !== $default) {
                $values[$axis['tag']] = $value;
            }

            // The shaper normalizes in floats, bends the result through the axis map, and rounds to 16.16.
            $coordinate = match (true) {
                $value === $default => 0.0,
                $value < $default => Float32::div(Float32::sub($value, $default), Float32::sub($default, $low)),
                default => Float32::div(Float32::sub($value, $default), Float32::sub($high, $default)),
            };
            $coordinate = Float32::round(Float32::mul($coordinate, 65536.0));

            if ($this->shaperBendsAxes && $this->segmentMaps[$index] !== []) {
                $coordinate = Float32::round(Float32::mul(
                    self::mapFloat($this->segmentMaps[$index], Float32::div($coordinate, 65536.0)),
                    65536.0
                ));
            }

            $shaping[] = $coordinate;

            // The rasterizer gets the value as a 16.16 number and works in that all along.
            $design = (int) Float32::mul($value, 65536.0);
            $fixed = match (true) {
                $design > $axis['default'] => $design >= $axis['maximum']
                    ? 0x10000
                    : Fixed16::divFix($design - $axis['default'], $axis['maximum'] - $axis['default']),
                $design < $axis['default'] => $design <= $axis['minimum']
                    ? -0x10000
                    : Fixed16::divFix($design - $axis['default'], $axis['default'] - $axis['minimum']),
                default => 0,
            };

            if ($this->rasterizerBendsAxes && $this->segmentMaps[$index] !== []) {
                $fixed = self::mapFixed($this->segmentMaps[$index], $fixed);
            }

            $rasterizing[] = $fixed;
        }

        if ($this->hasFurtherBending && $this->bendingStore !== null) {
            $this->bendFurther($shaping, $rasterizing);
        }

        // The shaper keeps its coordinates in 2.14.
        $coordinates = array_map(static fn (int $coordinate): int => ($coordinate + 2) >> 2, $shaping);

        return new VariationLocation($coordinates, $rasterizing, $values, $axisValues);
    }

    /**
     * The second version of `avar` adds a correction to every axis that comes out of an item variation store
     * of its own, which is evaluated with the coordinates as they stand after the axis maps.
     *
     * @param list<int> $shaping in and out, in 16.16
     * @param list<int> $rasterizing in and out, in 16.16
     */
    private function bendFurther(array &$shaping, array &$rasterizing): void
    {
        $bendingStore = $this->bendingStore;

        if ($bendingStore === null) {
            return;
        }

        if ($this->shaperBendsAxes) {
            $in214 = array_map(static fn (int $coordinate): int => Float32::round(Float32::div($coordinate, 4.0)), $shaping);
            $store = $bendingStore->evaluate(new VariationLocation($in214, []));

            foreach ($shaping as $index => &$coordinate) {
                $delta = $store->shapingDelta(...self::bendingIndices($index));
                $coordinate += Float32::round(min(max(Float32::mul($delta, 4.0), -131072.0), 131072.0));
                $coordinate = min(max($coordinate, -65536), 65536);
            }

            unset($coordinate);
        }

        if ($this->rasterizerBendsAxes) {
            $store = $bendingStore->evaluate(new VariationLocation([], $rasterizing));

            foreach ($rasterizing as $index => &$coordinate) {
                // The store gives its delta in 2.14; in 16.16 it is four times as much.
                $coordinate += $store->rasterizingDelta(...self::bendingIndices($index)) << 2;
                $coordinate = min(max($coordinate, -0x10000), 0x10000);
            }

            unset($coordinate);
        }
    }

    /**
     * @return array{0:int, 1:int}
     */
    private function bendingIndices(int $index): array
    {
        return $this->bendingIndexMap === null ? [0, $index] : $this->bendingIndexMap->map($index);
    }

    private function readAvar(OpenTypeReader $reader): void
    {
        $avar = $reader->table('avar');

        if ($avar === null) {
            return;
        }

        try {
            $offset = $avar['offset'];
            $version = $reader->uint32($offset);
            $majorVersion = $version >> 16;

            if ($majorVersion !== 1 && $majorVersion !== 2) {
                return;
            }

            $this->shaperBendsAxes = true;
            // The rasterizer takes a table of version 1.0 or 2.0 only.
            $this->rasterizerBendsAxes = ($version & 0xFFFF) === 0;

            if ($reader->uint16($offset + 6) !== count($this->axes)) {
                throw new InvalidFontException('The avar table names another number of axes than the fvar table.');
            }

            for ($index = 0, $cursor = $offset + 8; $index < count($this->axes); $index++) {
                $pairCount = $reader->uint16($cursor);
                $reader->assertRoom($cursor + 2, $pairCount * 4);
                $pairs = [];

                for ($pair = 0; $pair < $pairCount; $pair++) {
                    $pairs[] = [$reader->int16($cursor + 2 + ($pair * 4)), $reader->int16($cursor + 4 + ($pair * 4))];
                }

                $this->segmentMaps[$index] = $pairs;
                $cursor += 2 + ($pairCount * 4);
            }

            if ($majorVersion < 2) {
                return;
            }

            $indexMapOffset = $reader->uint32($cursor);
            $storeOffset = $reader->uint32($cursor + 4);
            $this->bendingStore = ItemVariationStore::load($reader, $offset + $storeOffset);
            $this->bendingIndexMap = DeltaSetIndexMap::load($reader, $offset + $indexMapOffset);
            $this->hasFurtherBending = $this->bendingStore !== null;
        } catch (InvalidFontException) {
            // A table that cannot be read bends nothing, in either engine.
            $this->segmentMaps = array_fill(0, count($this->axes), []);
            $this->shaperBendsAxes = false;
            $this->rasterizerBendsAxes = false;
            $this->hasFurtherBending = false;
        }
    }

    /**
     * The axis map of the shaper: the coordinate in, the bent coordinate out, in floats from −1 to 1.
     *
     * @param list<array{0:int, 1:int}> $pairs
     */
    private static function mapFloat(array $pairs, float $value): float
    {
        $count = count($pairs);
        $from = static fn (int $index): float => $pairs[$index][0] / 16384.0;
        $to = static fn (int $index): float => $pairs[$index][1] / 16384.0;

        if ($count === 0) {
            return $value;
        }

        if ($count === 1) {
            return Float32::add(Float32::sub($value, $from(0)), $to(0));
        }

        // A map that starts or ends with two entries for −1 or for 1 leaves the redundant one out.
        $start = $from(0) === -1.0 && $to(0) === -1.0 && $from(1) === -1.0 ? 1 : 0;
        $end = $count - ($from($count - 1) === 1.0 && $to($count - 1) === 1.0 && $from($count - 2) === 1.0 ? 1 : 0);

        for ($index = $start; $index < $end; $index++) {
            if ($value === $from($index)) {
                // Several entries for one coordinate: the middle one of three, otherwise the one nearer to 0.
                $last = $index;

                while ($last + 1 < $end && $value === $from($last + 1)) {
                    $last++;
                }

                return match (true) {
                    $index === $last => $to($index),
                    $index + 2 === $last => $to($index + 1),
                    $value < 0 => $to($last),
                    $value > 0 => $to($index),
                    abs($to($index)) < abs($to($last)) => $to($index),
                    default => $to($last),
                };
            }
        }

        // The coordinate lies between two entries: it is shifted at the ends of the map and bent in between.
        $index = $start;

        while ($index < $end && $value >= $from($index)) {
            $index++;
        }

        if ($index === $start) {
            return Float32::add(Float32::sub($value, $from($start)), $to($start));
        }

        if ($index === $end) {
            return Float32::add(Float32::sub($value, $from($end - 1)), $to($end - 1));
        }

        $before = $index - 1;

        return Float32::add(
            $to($before),
            Float32::div(
                Float32::mul(Float32::sub($to($index), $to($before)), Float32::sub($value, $from($before))),
                Float32::sub($from($index), $from($before))
            )
        );
    }

    /**
     * The axis map of the rasterizer: the coordinate in and out in 16.16. A coordinate on or behind the last
     * entry stays as it is.
     *
     * @param list<array{0:int, 1:int}> $pairs
     */
    private static function mapFixed(array $pairs, int $coordinate): int
    {
        for ($index = 1; $index < count($pairs); $index++) {
            $from = $pairs[$index][0] << 2;

            if ($coordinate < $from) {
                $fromBefore = $pairs[$index - 1][0] << 2;

                return Fixed16::mulDiv(
                    $coordinate - $fromBefore,
                    ($pairs[$index][1] << 2) - ($pairs[$index - 1][1] << 2),
                    $from - $fromBefore
                ) + ($pairs[$index - 1][1] << 2);
            }
        }

        return $coordinate;
    }
}
