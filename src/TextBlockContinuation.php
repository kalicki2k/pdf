<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Internal\TextLayout\TextBlockLine;

final readonly class TextBlockContinuation
{
    /**
     * @param list<TextBlockLine> $remainingLines
     *
     * @internal
     */
    public function __construct(
        private array $remainingLines,
        private float $contentWidth,
        private TextBlockOptions $options
    ) {}

    public function remainingLineCount(): int
    {
        return count($this->remainingLines);
    }

    /**
     * @return list<TextBlockLine>
     *
     * @internal
     */
    public function remainingLines(): array
    {
        return $this->remainingLines;
    }

    /**
     * @internal
     */
    public function contentWidth(): float
    {
        return $this->contentWidth;
    }

    /**
     * @internal
     */
    public function options(): TextBlockOptions
    {
        return $this->options;
    }
}
