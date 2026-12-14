<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TextLayout;

final readonly class TextBlockLine
{
    public function __construct(
        private string $text,
        private float $width,
        private float $xOffset
    ) {}

    public function text(): string
    {
        return $this->text;
    }

    public function width(): float
    {
        return $this->width;
    }

    public function xOffset(): float
    {
        return $this->xOffset;
    }
}
