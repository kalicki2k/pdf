<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

final readonly class FontMetrics
{
    /**
     * @param list<int> $widthsByCode
     */
    public function __construct(
        private array $widthsByCode,
        private int $missingWidth
    ) {}

    public function widthForCode(int $code): int
    {
        return $this->widthsByCode[$code] ?? $this->missingWidth;
    }

    public function widthForCharCode(int $charCode): int
    {
        return $this->widthForCode($charCode);
    }
}
