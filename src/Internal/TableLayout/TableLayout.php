<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TableLayout;

final readonly class TableLayout
{
    /**
     * @param list<float> $columnWidths
     * @param list<TableRowLayout> $bodyRows
     */
    public function __construct(
        private array $columnWidths,
        private ?TableRowLayout $headerRow,
        private array $bodyRows
    ) {}

    /**
     * @return list<float>
     */
    public function columnWidths(): array
    {
        return $this->columnWidths;
    }

    public function headerRow(): ?TableRowLayout
    {
        return $this->headerRow;
    }

    /**
     * @return list<TableRowLayout>
     */
    public function bodyRows(): array
    {
        return $this->bodyRows;
    }

    public function totalHeight(): float
    {
        $height = 0.0;

        if ($this->headerRow !== null) {
            $height += $this->headerRow->height();
        }

        foreach ($this->bodyRows as $row) {
            $height += $row->height();
        }

        return round($height, 4);
    }
}
