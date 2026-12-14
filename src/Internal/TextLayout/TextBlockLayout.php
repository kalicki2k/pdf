<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TextLayout;

final readonly class TextBlockLayout
{
    /**
     * @param list<TextBlockLine> $lines
     */
    public function __construct(
        private array $lines,
        private float $lineHeight
    ) {}

    /**
     * @return list<TextBlockLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function lineCount(): int
    {
        return count($this->lines);
    }

    public function lineHeight(): float
    {
        return $this->lineHeight;
    }

    public function height(): float
    {
        return round($this->lineCount() * $this->lineHeight, 4);
    }
}
