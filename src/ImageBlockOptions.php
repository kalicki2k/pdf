<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * Narrow sizing and alignment options for atomic image blocks in mixed-content flow.
 */
final readonly class ImageBlockOptions
{
    private function __construct(
        private ?float $maxHeight = null,
        private TextAlignment $alignment = TextAlignment::Left
    ) {}

    public static function fitToRegionWidth(): self
    {
        return new self();
    }

    /**
     * @throws ValidationException
     */
    public function withMaxHeight(float $maxHeight): self
    {
        if (!is_finite($maxHeight) || $maxHeight <= 0.0) {
            throw new ValidationException('Image block max height must be a positive finite number in PDF points.');
        }

        return new self($maxHeight, $this->alignment);
    }

    public function withAlignment(TextAlignment $alignment): self
    {
        return new self($this->maxHeight, $alignment);
    }

    public function maxHeight(): ?float
    {
        return $this->maxHeight;
    }

    public function alignment(): TextAlignment
    {
        return $this->alignment;
    }
}
