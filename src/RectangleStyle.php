<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Paint style for rectangle rendering.
 */
final readonly class RectangleStyle
{
    private function __construct(
        private bool $paintsStroke,
        private bool $paintsFill,
        private ?Color $strokeColor,
        private ?Color $fillColor
    ) {}

    public static function stroke(?Color $strokeColor = null): self
    {
        return new self(true, false, $strokeColor, null);
    }

    public static function fill(Color $fillColor): self
    {
        return new self(false, true, null, $fillColor);
    }

    public static function strokeAndFill(Color $fillColor, ?Color $strokeColor = null): self
    {
        return new self(true, true, $strokeColor, $fillColor);
    }

    public function paintsStroke(): bool
    {
        return $this->paintsStroke;
    }

    public function paintsFill(): bool
    {
        return $this->paintsFill;
    }

    public function strokeColor(): ?Color
    {
        return $this->strokeColor;
    }

    public function fillColor(): ?Color
    {
        return $this->fillColor;
    }
}
