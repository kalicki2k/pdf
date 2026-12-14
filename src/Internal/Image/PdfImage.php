<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

final readonly class PdfImage
{
    /**
     * @param string|null $palette raw RGB palette entries of an indexed image
     * @param PdfImage|null $softMask 8-bit grayscale alpha mask with the same dimensions as the image
     */
    public function __construct(
        public string $key,
        public string $path,
        public string $data,
        public int $width,
        public int $height,
        public int $bitsPerComponent,
        public string $colorSpaceName,
        public string $filterName,
        public ?ImageDecodeParameters $decodeParameters = null,
        public ?string $palette = null,
        public ?PdfImage $softMask = null
    ) {}
}
