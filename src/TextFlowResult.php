<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Summary of a completed document-level text flow operation.
 */
final readonly class TextFlowResult
{
    public function __construct(
        private bool $complete,
        private int $pagesUsed,
        private int $pagesCreated,
        private Page $lastPage,
        private float $finalBaselineY,
        private int $lineCount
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

    public function finalBaselineY(): float
    {
        return $this->finalBaselineY;
    }

    public function lineCount(): int
    {
        return $this->lineCount;
    }
}
