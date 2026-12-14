<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Content;

use Kalle\Pdf\RectangleStyle;

final readonly class DrawRectOperation implements PageOperation
{
    public function __construct(
        private float $x,
        private float $y,
        private float $width,
        private float $height,
        private float $strokeWidth,
        private RectangleStyle $style
    ) {}

    public function x(): float
    {
        return $this->x;
    }

    public function y(): float
    {
        return $this->y;
    }

    public function width(): float
    {
        return $this->width;
    }

    public function height(): float
    {
        return $this->height;
    }

    public function strokeWidth(): float
    {
        return $this->strokeWidth;
    }

    public function style(): RectangleStyle
    {
        return $this->style;
    }
}
