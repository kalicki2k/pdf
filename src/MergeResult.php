<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class MergeResult
{
    public function __construct(
        private int $sourcesMerged,
        private int $pagesAppended,
        private ?Page $firstAppendedPage,
        private ?Page $lastAppendedPage
    ) {}

    public function sourcesMerged(): int
    {
        return $this->sourcesMerged;
    }

    public function pagesAppended(): int
    {
        return $this->pagesAppended;
    }

    public function firstAppendedPage(): ?Page
    {
        return $this->firstAppendedPage;
    }

    public function lastAppendedPage(): ?Page
    {
        return $this->lastAppendedPage;
    }

    public function isEmpty(): bool
    {
        return $this->pagesAppended === 0;
    }
}
