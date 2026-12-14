<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class TextOptions
{
    private function __construct(
        private ?Font $font = null,
        private ?Color $color = null
    ) {}

    public static function withFont(Font $font): self
    {
        return new self($font, null);
    }

    public static function withColor(Color $color): self
    {
        return new self(null, $color);
    }

    public static function defaults(): self
    {
        return new self();
    }

    public function andFont(Font $font): self
    {
        return new self($font, $this->color);
    }

    public function andColor(Color $color): self
    {
        return new self($this->font, $color);
    }

    public function font(): ?Font
    {
        return $this->font;
    }

    public function color(): ?Color
    {
        return $this->color;
    }
}
