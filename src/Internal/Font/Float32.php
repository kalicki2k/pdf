<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

/**
 * Arithmetic in single precision, as the shaping engine of a browser sums the variation deltas of a font:
 * every intermediate result is rounded to the nearest value a 32-bit float can hold, so that a sum which
 * lies close to a rounding limit falls on the same side as theirs.
 */
final class Float32
{
    public static function of(float $value): float
    {
        $single = unpack('e', pack('e', $value));

        $single = $single === false ? null : ($single[1] ?? null);

        return is_float($single) ? $single : $value;
    }

    public static function add(float $a, float $b): float
    {
        return self::of($a + $b);
    }

    public static function sub(float $a, float $b): float
    {
        return self::of($a - $b);
    }

    public static function mul(float $a, float $b): float
    {
        return self::of($a * $b);
    }

    public static function div(float $a, float $b): float
    {
        return self::of($a / $b);
    }

    /**
     * To the nearest whole number, with half of it up, as the shaping engine of a browser rounds: it rounds
     * towards positive infinity, so that −2.5 becomes −2 and not −3. The sum is formed in double precision,
     * as it does, in which a single-precision value and a half are exact.
     */
    public static function round(float $value): int
    {
        return (int) floor((float) $value + 0.5);
    }
}
