<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Navigation;

use Kalle\Pdf\Internal\TextLayout\TextBlockLayout;

final readonly class TableOfContentsPageFragment
{
    /**
     * @param list<TableOfContentsRowLayout> $rowLayouts
     * @param list<TableOfContentsEntry> $remainingEntries
     */
    public function __construct(
        private ?TextBlockLayout $titleLayout,
        private array $rowLayouts,
        private float $height,
        private float $finalY,
        private array $remainingEntries
    ) {}

    public function titleLayout(): ?TextBlockLayout
    {
        return $this->titleLayout;
    }

    /**
     * @return list<TableOfContentsRowLayout>
     */
    public function rowLayouts(): array
    {
        return $this->rowLayouts;
    }

    public function height(): float
    {
        return $this->height;
    }

    public function finalY(): float
    {
        return $this->finalY;
    }

    /**
     * @return list<TableOfContentsEntry>
     */
    public function remainingEntries(): array
    {
        return $this->remainingEntries;
    }

    public function titleRendered(): bool
    {
        return $this->titleLayout !== null;
    }

    public function entryCount(): int
    {
        return count($this->rowLayouts);
    }

    public function hasContinuation(): bool
    {
        return $this->remainingEntries !== [];
    }
}
