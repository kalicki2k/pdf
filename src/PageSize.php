<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * Physical page dimensions in PDF points.
 */
final readonly class PageSize
{
    public function __construct(private float $width, private float $height)
    {
        if (!is_finite($this->width) || $this->width <= 0.0) {
            throw new ValidationException('Page width must be a positive finite number in PDF points.');
        }

        if (!is_finite($this->height) || $this->height <= 0.0) {
            throw new ValidationException('Page height must be a positive finite number in PDF points.');
        }
    }

    public static function A4(): self
    {
        return new self(595.28, 841.89);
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
