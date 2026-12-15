<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Vertical metrics of a font in em units: multiply a value by the font size in points.
 *
 * Positions are distances from the baseline with positive values above it. The library derives them from
 * the font tables and synthesizes underline and strikethrough values when a font does not declare them.
 *
 * The ascent, descent and line gap are the set that counts for the font, as layout engines give it: a font
 * carries three sets and selects one by a flag in its `OS/2` table, and without the flag those of its `hhea`
 * table count. The three are {@see hheaLineMetrics()}, {@see typoLineMetrics()} and {@see winLineMetrics()}.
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
        private float $strikeoutThickness,
        private ?LineMetrics $hheaLineMetrics = null,
        private ?LineMetrics $typoLineMetrics = null,
        private ?LineMetrics $winLineMetrics = null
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

    /**
     * The line metrics of the `hhea` table of the font, or null for the built-in Helvetica.
     */
    public function hheaLineMetrics(): ?LineMetrics
    {
        return $this->hheaLineMetrics;
    }

    /**
     * The line metrics the font declares for typography in its `OS/2` table, or null when it declares none.
     */
    public function typoLineMetrics(): ?LineMetrics
    {
        return $this->typoLineMetrics;
    }

    /**
     * The line metrics the font declares for Windows in its `OS/2` table, or null when it declares none.
     */
    public function winLineMetrics(): ?LineMetrics
    {
        return $this->winLineMetrics;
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
