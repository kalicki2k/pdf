<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * One set of the line metrics of a font in em units: multiply a value by the font size in points.
 *
 * A font carries three of them, and {@see FontMetrics} names the one that counts for it.
 */
final readonly class LineMetrics
{
    public function __construct(
        private float $ascent,
        private float $descent,
        private float $lineGap
    ) {}

    public function ascent(): float
    {
        return $this->ascent;
    }

    /**
     * Negative below the baseline.
     */
    public function descent(): float
    {
        return $this->descent;
    }

    public function lineGap(): float
    {
        return $this->lineGap;
    }
}
