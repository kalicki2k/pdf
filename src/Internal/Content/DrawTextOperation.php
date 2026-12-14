<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Content;

use Kalle\Pdf\Color;
use Kalle\Pdf\Internal\Text\TextRun;

final readonly class DrawTextOperation implements PageOperation
{
    public function __construct(
        private TextRun $textRun,
        private float $x,
        private float $y,
        private float $fontSize,
        private ?Color $color,
        private bool $underline = false,
        private bool $strikethrough = false,
        private float $characterSpacing = 0.0
    ) {}

    public function textRun(): TextRun
    {
        return $this->textRun;
    }

    public function x(): float
    {
        return $this->x;
    }

    public function y(): float
    {
        return $this->y;
    }

    public function fontSize(): float
    {
        return $this->fontSize;
    }

    public function color(): ?Color
    {
        return $this->color;
    }

    public function underline(): bool
    {
        return $this->underline;
    }

    public function strikethrough(): bool
    {
        return $this->strikethrough;
    }

    public function characterSpacing(): float
    {
        return $this->characterSpacing;
    }
}
