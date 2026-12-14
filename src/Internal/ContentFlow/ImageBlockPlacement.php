<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\ContentFlow;

final readonly class ImageBlockPlacement
{
    public function __construct(
        private float $x,
        private float $y,
        private float $width,
        private float $height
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
}
