<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

final readonly class ImageAssetReference
{
    public function __construct(
        private string $key
    ) {}

    public function key(): string
    {
        return $this->key;
    }
}
