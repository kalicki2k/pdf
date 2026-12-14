<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Navigation;

use Kalle\Pdf\Internal\TextLayout\TextBlockLine;

final readonly class TableOfContentsRowLayout
{
    /**
     * @param list<TextBlockLine> $titleLines
     */
    public function __construct(
        private TableOfContentsEntry $entry,
        private array $titleLines,
        private float $height,
        private float $pageNumberWidth,
        private ?string $leaderText,
        private ?float $leaderOffsetX
    ) {}

    public function entry(): TableOfContentsEntry
    {
        return $this->entry;
    }

    /**
     * @return list<TextBlockLine>
     */
    public function titleLines(): array
    {
        return $this->titleLines;
    }

    public function height(): float
    {
        return $this->height;
    }

    public function pageNumberWidth(): float
    {
        return $this->pageNumberWidth;
    }

    public function leaderText(): ?string
    {
        return $this->leaderText;
    }

    public function leaderOffsetX(): ?float
    {
        return $this->leaderOffsetX;
    }
}
