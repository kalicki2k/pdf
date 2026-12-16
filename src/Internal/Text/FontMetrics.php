<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Closure;

final readonly class FontMetrics
{
    /**
     * All vertical values are font units normalized to 1000 units per em.
     *
     * @param null|array<int, float> $widthsByCode the advance widths in thousandths of the em, not rounded; null for an instance of a variable font
     * @param null|Closure(int): float $widthOf the advance width of a code in thousandths of the em, for a font whose widths are worked out glyph by glyph; the code is the id of the glyph
     * @param null|array{ascent:int, descent:int, lineGap:int} $hheaLineMetrics the line metrics of the `hhea` table, which a built-in font has none of
     * @param null|array{ascent:int, descent:int, lineGap:int} $typoLineMetrics the line metrics the font declares for typography
     * @param null|array{ascent:int, descent:int, lineGap:int} $winLineMetrics the line metrics the font declares for Windows
     */
    public function __construct(
        private ?array $widthsByCode,
        private float $missingWidth,
        private int $ascent,
        private int $descent,
        private int $lineGap,
        private int $capHeight,
        private ?int $xHeight,
        private int $underlinePosition,
        private int $underlineThickness,
        private int $strikeoutPosition,
        private int $strikeoutThickness,
        private ?array $hheaLineMetrics = null,
        private ?array $typoLineMetrics = null,
        private ?array $winLineMetrics = null,
        private ?Closure $widthOf = null
    ) {}

    /**
     * The advance width of a code in thousandths of the em, not rounded.
     */
    public function widthForCode(int $code): float
    {
        if ($this->widthOf !== null) {
            return ($this->widthOf)($code);
        }

        return $this->widthsByCode[$code] ?? $this->missingWidth;
    }

    public function widthForCharCode(int $charCode): float
    {
        return $this->widthForCode($charCode);
    }

    public function ascent(): int
    {
        return $this->ascent;
    }

    public function descent(): int
    {
        return $this->descent;
    }

    public function lineGap(): int
    {
        return $this->lineGap;
    }

    /**
     * @return null|array{ascent:int, descent:int, lineGap:int}
     */
    public function hheaLineMetrics(): ?array
    {
        return $this->hheaLineMetrics;
    }

    /**
     * @return null|array{ascent:int, descent:int, lineGap:int}
     */
    public function typoLineMetrics(): ?array
    {
        return $this->typoLineMetrics;
    }

    /**
     * @return null|array{ascent:int, descent:int, lineGap:int}
     */
    public function winLineMetrics(): ?array
    {
        return $this->winLineMetrics;
    }

    public function capHeight(): int
    {
        return $this->capHeight;
    }

    public function xHeight(): ?int
    {
        return $this->xHeight;
    }

    /**
     * Distance from the baseline downwards to the top edge of the underline; negative values lie below the baseline.
     */
    public function underlinePosition(): int
    {
        return $this->underlinePosition;
    }

    public function underlineThickness(): int
    {
        return $this->underlineThickness;
    }

    /**
     * Distance from the baseline to the center of the strikethrough bar.
     */
    public function strikeoutPosition(): int
    {
        return $this->strikeoutPosition;
    }

    public function strikeoutThickness(): int
    {
        return $this->strikeoutThickness;
    }
}
