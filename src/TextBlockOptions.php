<?php

declare(strict_types=1);

namespace Kalle\Pdf;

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
        private ?RectangleStyle $boxStyle = null
    ) {}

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
}
