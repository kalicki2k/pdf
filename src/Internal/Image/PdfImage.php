<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

final readonly class PdfImage
{
    public function __construct(
        public string $key,
        public string $path,
        public string $data,
        public int $width,
        public int $height,
        public int $bitsPerComponent,
        public string $colorSpaceName,
        public string $filterName,
        public ?ImageDecodeParameters $decodeParameters = null
    ) {}
}
