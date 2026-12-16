<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

/**
 * Multiplication and division of 16.16 fixed-point numbers, as the rasterizer of a browser computes the
 * variation of a font in them: each result is rounded to the nearest whole number, half of it away from zero.
 */
final class Fixed16
{
    private const int ONE = 0x10000;

    /**
     * a × b.
     */
    public static function mulFix(int $a, int $b): int
    {
        $sign = 1;

        if ($a < 0) {
            $a = -$a;
            $sign = -$sign;
        }

        if ($b < 0) {
            $b = -$b;
            $sign = -$sign;
        }

        $product = intdiv($a * $b + self::ONE / 2, self::ONE);

        return $sign > 0 ? $product : -$product;
    }

    /**
     * a / b.
     */
    public static function divFix(int $a, int $b): int
    {
        if ($b === 0) {
            return 0x7FFFFFFF;
        }

        $sign = 1;

        if ($a < 0) {
            $a = -$a;
            $sign = -$sign;
        }

        if ($b < 0) {
            $b = -$b;
            $sign = -$sign;
        }

        $quotient = intdiv($a * self::ONE + ($b >> 1), $b);

        return $sign > 0 ? $quotient : -$quotient;
    }

    /**
     * a × b / c.
     */
    public static function mulDiv(int $a, int $b, int $c): int
    {
        if ($c === 0) {
            return 0x7FFFFFFF;
        }

        $sign = 1;

        if ($a < 0) {
            $a = -$a;
            $sign = -$sign;
        }

        if ($b < 0) {
            $b = -$b;
            $sign = -$sign;
        }

        if ($c < 0) {
            $c = -$c;
            $sign = -$sign;
        }

        $quotient = intdiv($a * $b + ($c >> 1), $c);

        return $sign > 0 ? $quotient : -$quotient;
    }

    /**
     * A value in 16.16 to whole units, to the nearest one, half of it up, as a rasterizer adds its point
     * deltas to an outline.
     */
    public static function toInt(int $value): int
    {
        return ($value + self::ONE / 2) >> 16;
    }
}
