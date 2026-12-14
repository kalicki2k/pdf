<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

final readonly class ImageDecodeParameters
{
    public function __construct(
        public int $predictor,
        public int $colors,
        public int $bitsPerComponent,
        public int $columns
    ) {}
}
