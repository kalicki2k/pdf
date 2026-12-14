<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class SpacerBlock implements ContentBlock
{
    private function __construct(
        private float $height
    ) {}

    /**
     * @throws ValidationException
     */
    public static function height(float $height): self
    {
        if (!is_finite($height) || $height <= 0.0) {
            throw new ValidationException('Spacer height must be a positive finite number in PDF points.');
        }

        return new self($height);
    }

    public function value(): float
    {
        return $this->height;
    }
}
