<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Content;

use Kalle\Pdf\LineStyle;

final readonly class DrawLineOperation implements PageOperation
{
    public function __construct(
        private float $x1,
        private float $y1,
        private float $x2,
        private float $y2,
        private float $strokeWidth,
        private LineStyle $style
    ) {}

    public function x1(): float
    {
        return $this->x1;
    }

    public function y1(): float
    {
        return $this->y1;
    }

    public function x2(): float
    {
        return $this->x2;
    }

    public function y2(): float
    {
        return $this->y2;
    }

    public function strokeWidth(): float
    {
        return $this->strokeWidth;
    }

    public function style(): LineStyle
    {
        return $this->style;
    }
}
