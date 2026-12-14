<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class TextOptions
{
    private function __construct(
        private ?Font $font = null,
        private ?Color $color = null,
        private float $characterSpacing = 0.0,
        private bool $underline = false,
        private bool $strikethrough = false
    ) {}

    public static function withFont(Font $font): self
    {
        return new self($font, null);
    }

    public static function withColor(Color $color): self
    {
        return new self(null, $color);
    }

    /**
     * Character spacing in PDF points, added between characters and never after the last one.
     *
     * @throws ValidationException
     */
    public static function withCharacterSpacing(float $spacing): self
    {
        self::assertFiniteSpacing($spacing);

        return new self(null, null, $spacing);
    }

    public static function withUnderline(): self
    {
        return new self(null, null, 0.0, true);
    }

    public static function withStrikethrough(): self
    {
        return new self(null, null, 0.0, false, true);
    }

    public static function defaults(): self
    {
        return new self();
    }

    public function andFont(Font $font): self
    {
        return new self($font, $this->color, $this->characterSpacing, $this->underline, $this->strikethrough);
    }

    public function andColor(Color $color): self
    {
        return new self($this->font, $color, $this->characterSpacing, $this->underline, $this->strikethrough);
    }

    /**
     * @throws ValidationException
     */
    public function andCharacterSpacing(float $spacing): self
    {
        self::assertFiniteSpacing($spacing);

        return new self($this->font, $this->color, $spacing, $this->underline, $this->strikethrough);
    }

    public function andUnderline(): self
    {
        return new self($this->font, $this->color, $this->characterSpacing, true, $this->strikethrough);
    }

    public function andStrikethrough(): self
    {
        return new self($this->font, $this->color, $this->characterSpacing, $this->underline, true);
    }

    public function font(): ?Font
    {
        return $this->font;
    }

    public function color(): ?Color
    {
        return $this->color;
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

    /**
     * @throws ValidationException
     */
    private static function assertFiniteSpacing(float $spacing): void
    {
        if (!is_finite($spacing)) {
            throw new ValidationException('Character spacing must be a finite number in PDF points.');
        }
    }
}
