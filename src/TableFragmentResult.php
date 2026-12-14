<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class TableFragmentResult
{
    public function __construct(
        private int $rowCount,
        private bool $headerRendered,
        private float $height,
        private float $finalY,
        private ?TableContinuation $continuation
    ) {}

    public function rowCount(): int
    {
        return $this->rowCount;
    }

    public function headerRendered(): bool
    {
        return $this->headerRendered;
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

    public function continuation(): ?TableContinuation
    {
        return $this->continuation;
    }
}
