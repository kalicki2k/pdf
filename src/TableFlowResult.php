<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Summary of a completed document-level table flow operation.
 */
final readonly class TableFlowResult
{
    public function __construct(
        private bool $complete,
        private int $pagesUsed,
        private int $pagesCreated,
        private Page $lastPage,
        private float $finalY,
        private int $rowCount,
        private bool $headerRendered
    ) {}

    public function isComplete(): bool
    {
        return $this->complete;
    }

    public function pagesUsed(): int
    {
        return $this->pagesUsed;
    }

    public function pagesCreated(): int
    {
        return $this->pagesCreated;
    }

    public function lastPage(): Page
    {
        return $this->lastPage;
    }

    public function finalY(): float
    {
        return $this->finalY;
    }

    public function rowCount(): int
    {
        return $this->rowCount;
    }

    public function headerRendered(): bool
    {
        return $this->headerRendered;
    }
}
