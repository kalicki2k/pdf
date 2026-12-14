<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

final readonly class FontMetrics
{
    /**
     * All vertical values are font units normalized to 1000 units per em.
     *
     * @param list<int> $widthsByCode
     */
    public function __construct(
        private array $widthsByCode,
        private int $missingWidth,
        private int $ascent,
        private int $descent,
        private int $lineGap,
        private int $capHeight,
        private ?int $xHeight,
        private int $underlinePosition,
        private int $underlineThickness,
        private int $strikeoutPosition,
        private int $strikeoutThickness
    ) {}

    public function widthForCode(int $code): int
    {
        return $this->widthsByCode[$code] ?? $this->missingWidth;
    }

    public function widthForCharCode(int $charCode): int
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
