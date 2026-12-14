<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;
use LogicException;

final readonly class TableColumn
{
    private function __construct(
        private string $kind,
        private float $value
    ) {}

    /**
     * @throws ValidationException
     */
    public static function flex(float $flex): self
    {
        if (!is_finite($flex) || $flex <= 0.0) {
            throw new ValidationException('Table column flex must be a positive finite number.');
        }

        return new self('flex', $flex);
    }

    /**
     * @throws ValidationException
     */
    public static function fixed(float $width): self
    {
        if (!is_finite($width) || $width <= 0.0) {
            throw new ValidationException('Table column width must be a positive finite number.');
        }

        return new self('fixed', $width);
    }

    public function isFlex(): bool
    {
        return $this->kind === 'flex';
    }

    public function isFixed(): bool
    {
        return $this->kind === 'fixed';
    }

    public function flexFactor(): float
    {
        if (!$this->isFlex()) {
            throw new LogicException('This table column does not use flex sizing.');
        }

        return $this->value;
    }

    public function fixedWidth(): float
    {
        if (!$this->isFixed()) {
            throw new LogicException('This table column does not use fixed sizing.');
        }

        return $this->value;
    }
}
