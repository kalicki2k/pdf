<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class TableResult
{
    public function __construct(
        private int $rowCount,
        private bool $headerRendered,
        private float $height,
        private float $finalY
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
}
