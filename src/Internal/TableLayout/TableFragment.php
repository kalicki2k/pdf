<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TableLayout;

final readonly class TableFragment
{
    /**
     * @param list<float> $columnWidths
     * @param list<TableRowLayout> $renderedRows
     * @param list<TableRowLayout> $remainingRows
     */
    public function __construct(
        private array $columnWidths,
        private ?TableRowLayout $headerRow,
        private array $renderedRows,
        private array $remainingRows
    ) {}

    public function renderedRowCount(): int
    {
        return count($this->renderedRows);
    }

    public function remainingRowCount(): int
    {
        return count($this->remainingRows);
    }

    public function headerRendered(): bool
    {
        return $this->headerRow !== null;
    }

    public function hasOverflow(): bool
    {
        return $this->remainingRows !== [];
    }

    public function height(): float
    {
        return $this->renderedLayout()->totalHeight();
    }

    public function renderedLayout(): TableLayout
    {
        return new TableLayout($this->columnWidths, $this->headerRow, $this->renderedRows);
    }

    public function continuationLayout(): TableLayout
    {
        return new TableLayout($this->columnWidths, $this->headerRow, $this->remainingRows);
    }
}
