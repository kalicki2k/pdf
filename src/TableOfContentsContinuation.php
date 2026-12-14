<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Internal\Navigation\TableOfContentsEntry;

final readonly class TableOfContentsContinuation
{
    /**
     * @param list<TableOfContentsEntry> $remainingEntries
     *
     * @internal
     */
    public function __construct(
        private array $remainingEntries,
        private TableOfContentsOptions $options,
        private float $pageNumberColumnWidth,
        private string $documentContextId
    ) {}

    public function remainingEntryCount(): int
    {
        return count($this->remainingEntries);
    }

    /**
     * @return list<TableOfContentsEntry>
     *
     * @internal
     */
    public function remainingEntries(): array
    {
        return $this->remainingEntries;
    }

    /**
     * @internal
     */
    public function options(): TableOfContentsOptions
    {
        return $this->options;
    }

    /**
     * @internal
     */
    public function pageNumberColumnWidth(): float
    {
        return $this->pageNumberColumnWidth;
    }

    /**
     * @internal
     */
    public function documentContextId(): string
    {
        return $this->documentContextId;
    }
}
