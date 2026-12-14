<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * Padding in PDF points for text-block box rendering.
 */
final readonly class Padding
{
    private function __construct(
        private float $top,
        private float $right,
        private float $bottom,
        private float $left
    ) {}

    /**
     * @throws ValidationException
     */
    public static function uniform(float $value): self
    {
        self::assertInset($value, 'Padding');

        return new self($value, $value, $value, $value);
    }

    /**
     * @throws ValidationException
     */
    public static function symmetric(float $vertical, float $horizontal): self
    {
        self::assertInset($vertical, 'Vertical padding');
        self::assertInset($horizontal, 'Horizontal padding');

        return new self($vertical, $horizontal, $vertical, $horizontal);
    }

    /**
     * @throws ValidationException
     */
    public static function of(float $top, float $right, float $bottom, float $left): self
    {
        self::assertInset($top, 'Top padding');
        self::assertInset($right, 'Right padding');
        self::assertInset($bottom, 'Bottom padding');
        self::assertInset($left, 'Left padding');

        return new self($top, $right, $bottom, $left);
    }

    public static function zero(): self
    {
        return new self(0.0, 0.0, 0.0, 0.0);
    }

    public function top(): float
    {
        return $this->top;
    }

    public function right(): float
    {
        return $this->right;
    }

    public function bottom(): float
    {
        return $this->bottom;
    }

    public function left(): float
    {
        return $this->left;
    }

    public function horizontal(): float
    {
        return round($this->left + $this->right, 4);
    }

    public function vertical(): float
    {
        return round($this->top + $this->bottom, 4);
    }

    private static function assertInset(float $value, string $name): void
    {
        if (!is_finite($value) || $value < 0.0) {
            throw new ValidationException(sprintf('%s must be a non-negative finite number in PDF points.', $name));
        }
    }
}
