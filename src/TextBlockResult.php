<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Basic rendering metrics returned by {@see Page::drawTextBlock()}.
 */
final readonly class TextBlockResult
{
    public function __construct(
        private int $lineCount,
        private float $height,
        private float $finalBaselineY,
        private float $outerWidth,
        private float $outerHeight
    ) {}

    public function lineCount(): int
    {
        return $this->lineCount;
    }

    public function height(): float
    {
        return $this->height;
    }

    public function contentHeight(): float
    {
        return $this->height;
    }

    public function finalBaselineY(): float
    {
        return $this->finalBaselineY;
    }

    public function outerWidth(): float
    {
        return $this->outerWidth;
    }

    public function outerHeight(): float
    {
        return $this->outerHeight;
    }
}
