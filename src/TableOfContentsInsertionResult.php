<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class TableOfContentsInsertionResult
{
    public function __construct(
        private int $pagesInserted,
        private ?Page $firstTocPage,
        private ?Page $lastTocPage,
        private ?float $finalY
    ) {}

    public function isEmpty(): bool
    {
        return $this->pagesInserted === 0;
    }

    public function pagesInserted(): int
    {
        return $this->pagesInserted;
    }

    public function firstTocPage(): ?Page
    {
        return $this->firstTocPage;
    }

    public function lastTocPage(): ?Page
    {
        return $this->lastTocPage;
    }

    public function finalY(): ?float
    {
        return $this->finalY;
    }
}
