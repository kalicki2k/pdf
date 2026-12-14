<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * Region definition for eager page-number stamping.
 *
 * Width defines the available horizontal space for alignment. The number text is rendered
 * on the provided baseline `y` coordinate using the existing text pipeline.
 */
final readonly class PageNumberRegion
{
    private function __construct(
        private float $x,
        private float $y,
        private float $width,
        private TextAlignment $alignment
    ) {}

    /**
     * @throws ValidationException
     */
    public static function of(float $x, float $y, float $width, TextAlignment $alignment): self
    {
        self::assertCoordinate($x, 'Page number region x');
        self::assertCoordinate($y, 'Page number region y');
        self::assertPositiveFinite($width, 'Page number region width');

        return new self($x, $y, $width, $alignment);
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

    public function alignment(): TextAlignment
    {
        return $this->alignment;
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
