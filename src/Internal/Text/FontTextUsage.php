<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

final readonly class FontTextUsage
{
    /**
     * @param array<int, int> $codePointByCodeUnit
     */
    public function __construct(
        private array $codePointByCodeUnit,
        private int $codeUnitByteLength
    ) {}

    /**
     * @return array<int, int>
     */
    public function codePointByCodeUnit(): array
    {
        return $this->codePointByCodeUnit;
    }

    public function codeUnitByteLength(): int
    {
        return $this->codeUnitByteLength;
    }
}
