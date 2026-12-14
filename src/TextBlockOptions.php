<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * Options for wrapped text-block layout.
 */
final readonly class TextBlockOptions
{
    public function __construct(
        private ?Font $font = null,
        private float $fontSize = 12.0,
        private ?float $lineHeight = null,
        private TextAlignment $alignment = TextAlignment::Left,
        private ?Color $color = null,
        private ?Padding $padding = null,
        private ?RectangleStyle $boxStyle = null,
        private float $characterSpacing = 0.0,
        private bool $underline = false,
        private bool $strikethrough = false
    ) {
        if (!is_finite($characterSpacing)) {
            throw new ValidationException('Character spacing must be a finite number in PDF points.');
        }
    }

    public function font(): ?Font
    {
        return $this->font;
    }

    public function fontSize(): float
    {
        return $this->fontSize;
    }

    public function lineHeight(): ?float
    {
        return $this->lineHeight;
    }

    public function alignment(): TextAlignment
    {
        return $this->alignment;
    }

    public function color(): ?Color
    {
        return $this->color;
    }

    public function padding(): ?Padding
    {
        return $this->padding;
    }

    public function boxStyle(): ?RectangleStyle
    {
        return $this->boxStyle;
    }

    public function characterSpacing(): float
    {
        return $this->characterSpacing;
    }

    public function underline(): bool
    {
        return $this->underline;
    }

    public function strikethrough(): bool
    {
        return $this->strikethrough;
    }
}
