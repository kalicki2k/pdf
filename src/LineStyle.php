<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Stroke style for line rendering.
 */
final readonly class LineStyle
{
    public function __construct(
        private ?Color $strokeColor = null
    ) {}

    public static function withColor(Color $strokeColor): self
    {
        return new self($strokeColor);
    }

    public function strokeColor(): ?Color
    {
        return $this->strokeColor;
    }
}
