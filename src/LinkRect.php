<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class LinkRect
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
        self::assertCoordinate($x, 'Link rectangle x');
        self::assertCoordinate($y, 'Link rectangle y');
        self::assertPositiveFinite($width, 'Link rectangle width');
        self::assertPositiveFinite($height, 'Link rectangle height');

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

    public function maxX(): float
    {
        return round($this->x + $this->width, 4);
    }

    public function maxY(): float
    {
        return round($this->y + $this->height, 4);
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
