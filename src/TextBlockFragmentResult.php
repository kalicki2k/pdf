<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class TextBlockFragmentResult
{
    public function __construct(
        private int $lineCount,
        private float $contentHeight,
        private float $outerWidth,
        private float $outerHeight,
        private float $finalBaselineY,
        private ?TextBlockContinuation $continuation
    ) {}

    public function lineCount(): int
    {
        return $this->lineCount;
    }

    public function contentHeight(): float
    {
        return $this->contentHeight;
    }

    public function outerWidth(): float
    {
        return $this->outerWidth;
    }

    public function outerHeight(): float
    {
        return $this->outerHeight;
    }

    public function finalBaselineY(): float
    {
        return $this->finalBaselineY;
    }

    public function hasContinuation(): bool
    {
        return $this->continuation !== null;
    }

    public function isComplete(): bool
    {
        return $this->continuation === null;
    }

    public function continuation(): ?TextBlockContinuation
    {
        return $this->continuation;
    }
}
