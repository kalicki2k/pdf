<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TextLayout;

final readonly class TextBlockFragment
{
    /**
     * @param list<TextBlockLine> $renderedLines
     * @param list<TextBlockLine> $remainingLines
     */
    public function __construct(
        private array $renderedLines,
        private array $remainingLines,
        private float $lineHeight
    ) {}

    /**
     * @return list<TextBlockLine>
     */
    public function renderedLines(): array
    {
        return $this->renderedLines;
    }

    /**
     * @return list<TextBlockLine>
     */
    public function remainingLines(): array
    {
        return $this->remainingLines;
    }

    public function renderedLineCount(): int
    {
        return count($this->renderedLines);
    }

    public function remainingLineCount(): int
    {
        return count($this->remainingLines);
    }

    public function lineHeight(): float
    {
        return $this->lineHeight;
    }

    public function contentHeight(): float
    {
        return round($this->renderedLineCount() * $this->lineHeight, 4);
    }

    public function hasOverflow(): bool
    {
        return $this->remainingLines !== [];
    }
}
