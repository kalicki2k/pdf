<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\ContentFlow;

use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\ImageBlockOptions;
use Kalle\Pdf\Internal\Image\ImageAssetStore;
use Kalle\Pdf\TextAlignment;

final readonly class ImageBlockSizer
{
    public function __construct(
        private ImageAssetStore $imageAssets
    ) {}

    public function placementFor(string $path, FlowRegion $region, ImageBlockOptions $options): ImageBlockPlacement
    {
        $image = $this->imageAssets->imageFor($this->imageAssets->resolvePath($path));
        $width = round($region->width(), 4);
        $height = round(($width / $image->width) * $image->height, 4);
        $maxHeight = $options->maxHeight();

        if ($maxHeight !== null && $height > ($maxHeight + 0.0001)) {
            $scale = $maxHeight / $height;
            $width = round($width * $scale, 4);
            $height = round($height * $scale, 4);
        }

        $offsetX = match ($options->alignment()) {
            TextAlignment::Left => 0.0,
            TextAlignment::Center => round(($region->width() - $width) / 2, 4),
            TextAlignment::Right => round($region->width() - $width, 4),
        };

        return new ImageBlockPlacement(
            round($region->x() + $offsetX, 4),
            round($region->y() - $height, 4),
            $width,
            $height
        );
    }
}
