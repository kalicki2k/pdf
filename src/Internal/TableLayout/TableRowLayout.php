<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TableLayout;

final readonly class TableRowLayout
{
    /**
     * @param list<TableCellLayout> $cells
     */
    public function __construct(
        private array $cells,
        private float $height
    ) {}

    /**
     * @return list<TableCellLayout>
     */
    public function cells(): array
    {
        return $this->cells;
    }

    public function height(): float
    {
        return $this->height;
    }
}
