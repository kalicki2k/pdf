<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * A document-flow region expressed in PDF points.
 *
 * Width remains the flowed content width. Height is the available outer fragment height for
 * fragment rendering, including padding or cell box styling when the flowed content uses them.
 * Document-level mixed-content flow interprets `y` as the current top edge of the region.
 */
final readonly class FlowRegion
{
    private function __construct(
        private float $x,
        private float $y,
        private float $width,
        private float $height
    ) {}

    /**
     * @throws ValidationException
     */
    public static function of(float $x, float $y, float $width, float $height): self
    {
        self::assertCoordinate($x, 'Flow region x');
        self::assertCoordinate($y, 'Flow region y');
        self::assertPositiveFinite($width, 'Flow region width');
        self::assertPositiveFinite($height, 'Flow region height');

        return new self($x, $y, $width, $height);
    }

    public function x(): float
    {
        return $this->x;
    }

    public function y(): float
    {
        return $this->y;
    }

    public function width(): float
    {
        return $this->width;
    }

    public function height(): float
    {
        return $this->height;
    }

    private static function assertCoordinate(float $value, string $name): void
    {
        if (!is_finite($value)) {
            throw new ValidationException(sprintf('%s must be a finite number in PDF points.', $name));
        }
    }

    private static function assertPositiveFinite(float $value, string $name): void
    {
        if (!is_finite($value) || $value <= 0.0) {
            throw new ValidationException(sprintf('%s must be a positive finite number in PDF points.', $name));
        }
    }
}
