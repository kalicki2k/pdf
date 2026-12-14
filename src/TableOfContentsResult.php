<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class TableOfContentsResult
{
    public function __construct(
        private int $entryCount,
        private bool $titleRendered,
        private float $height,
        private float $finalY,
        private ?TableOfContentsContinuation $continuation
    ) {}

    public function entryCount(): int
    {
        return $this->entryCount;
    }

    public function titleRendered(): bool
    {
        return $this->titleRendered;
    }

    public function height(): float
    {
        return $this->height;
    }

    public function finalY(): float
    {
        return $this->finalY;
    }

    public function hasContinuation(): bool
    {
        return $this->continuation !== null;
    }

    public function isComplete(): bool
    {
        return $this->continuation === null;
    }

    public function continuation(): ?TableOfContentsContinuation
    {
        return $this->continuation;
    }
}
