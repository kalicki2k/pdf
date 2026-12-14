<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Internal\Image\ImageAssetReference;

final readonly class ImageResource
{
    public function __construct(public ImageAssetReference $asset, public string $resourceName) {}
}
