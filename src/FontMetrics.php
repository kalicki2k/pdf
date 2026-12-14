<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Vertical metrics of a font in em units: multiply a value by the font size in points.
 *
 * Positions are distances from the baseline with positive values above it. The library derives them from
 * the font tables and synthesizes underline and strikethrough values when a font does not declare them.
 */
final readonly class FontMetrics
{
    public function __construct(
        private float $ascent,
        private float $descent,
        private float $lineGap,
        private float $capHeight,
        private ?float $xHeight,
        private float $underlinePosition,
        private float $underlineThickness,
        private float $strikeoutPosition,
        private float $strikeoutThickness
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

    public function capHeight(): float
    {
        return $this->capHeight;
    }

    /**
     * Null when the font does not declare an x-height.
     */
    public function xHeight(): ?float
    {
        return $this->xHeight;
    }

    /**
     * Distance from the baseline down to the top edge of the underline; negative values lie below the baseline.
     */
    public function underlinePosition(): float
    {
        return $this->underlinePosition;
    }

    public function underlineThickness(): float
    {
        return $this->underlineThickness;
    }

    /**
     * Distance from the baseline to the center of the strikethrough bar.
     */
    public function strikeoutPosition(): float
    {
        return $this->strikeoutPosition;
    }

    public function strikeoutThickness(): float
    {
        return $this->strikeoutThickness;
    }
}
