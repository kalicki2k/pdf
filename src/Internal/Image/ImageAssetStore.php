<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

use LogicException;

final class ImageAssetStore
{
    /** @var array<string, string> */
    private array $pathKeys = [];

    /** @var array<string, PdfImage> */
    private array $images = [];

    public function resolvePath(string $path): ImageAssetReference
    {
        $resolvedPath = realpath($path);

        if ($resolvedPath !== false && isset($this->pathKeys[$resolvedPath])) {
            return new ImageAssetReference($this->pathKeys[$resolvedPath]);
        }

        $image = ImageReader::fromPath($path);
        $this->images[$image->key] ??= $image;
        $this->pathKeys[$image->path] = $image->key;

        return new ImageAssetReference($image->key);
    }

    public function importAsset(PdfImage $image): ImageAssetReference
    {
        $this->images[$image->key] ??= $image;
        $this->pathKeys[$image->path] = $image->key;

        return new ImageAssetReference($image->key);
    }

    public function imageFor(ImageAssetReference $reference): PdfImage
    {
        $image = $this->images[$reference->key()] ?? null;

        if ($image === null) {
            throw new LogicException(sprintf('Image asset "%s" is not available in this store.', $reference->key()));
        }

        return $image;
    }

    public function snapshot(): ImageAssetCollection
    {
        return new ImageAssetCollection($this->images);
    }

    /**
     * @return list<PdfImage>
     */
    public function images(): array
    {
        return array_values($this->images);
    }
}
