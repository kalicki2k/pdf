<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Content;

use Kalle\Pdf\Internal\Image\ImageAssetReference;

final readonly class DrawImageOperation implements PageOperation
{
    public function __construct(
        private ImageAssetReference $image,
        private float $x,
        private float $y,
        private float $width,
        private float $height
    ) {}

    public function image(): ImageAssetReference
    {
        return $this->image;
    }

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
