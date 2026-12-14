<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Summary of an eager page-number stamping pass.
 */
final readonly class PageNumberResult
{
    public function __construct(
        private int $pagesNumbered,
        private int $firstNumber,
        private int $lastNumber
    ) {}

    public function pagesNumbered(): int
    {
        return $this->pagesNumbered;
    }

    public function firstNumber(): int
    {
        return $this->firstNumber;
    }

    public function lastNumber(): int
    {
        return $this->lastNumber;
    }
}
