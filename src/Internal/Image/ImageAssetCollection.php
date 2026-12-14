<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

use LogicException;

final readonly class ImageAssetCollection
{
    /**
     * @param array<string, PdfImage> $images
     */
    public function __construct(
        private array $images
    ) {}

    public function imageFor(ImageAssetReference $reference): PdfImage
    {
        $image = $this->images[$reference->key()] ?? null;

        if ($image === null) {
            throw new LogicException(sprintf('Image asset "%s" is not available in this collection.', $reference->key()));
        }

        return $image;
    }

    /**
     * @return list<PdfImage>
     */
    public function images(): array
    {
        return array_values($this->images);
    }
}
