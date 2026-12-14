<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TableLayout;

use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\TableColumn;

final class ColumnWidthResolver
{
    /**
     * @param list<TableColumn> $columns
     *
     * @return list<float>
     *
     * @throws ValidationException
     */
    public function resolve(array $columns, float $tableWidth): array
    {
        $fixedWidthTotal = 0.0;
        $totalFlex = 0.0;

        foreach ($columns as $column) {
            if ($column->isFixed()) {
                $fixedWidthTotal = round($fixedWidthTotal + round($column->fixedWidth(), 4), 4);
                continue;
            }

            $totalFlex = round($totalFlex + $column->flexFactor(), 4);
        }

        if ($fixedWidthTotal > ($tableWidth + 0.0001)) {
            throw new ValidationException('Fixed table column widths exceed the available table width.');
        }

        if ($totalFlex <= 0.0) {
            return array_map(
                static fn (TableColumn $column): float => round($column->fixedWidth(), 4),
                $columns
            );
        }

        $remainingWidth = round($tableWidth - $fixedWidthTotal, 4);

        if ($remainingWidth <= 0.0) {
            throw new ValidationException('Table flex columns require remaining table width after fixed columns are allocated.');
        }

        $columnWidths = [];
        $allocatedFlexWidth = 0.0;
        $remainingFlexColumns = 0;

        foreach ($columns as $column) {
            if ($column->isFlex()) {
                ++$remainingFlexColumns;
            }
        }

        foreach ($columns as $column) {
            if ($column->isFixed()) {
                $columnWidths[] = round($column->fixedWidth(), 4);

                continue;
            }

            --$remainingFlexColumns;

            if ($remainingFlexColumns === 0) {
                $columnWidths[] = round($remainingWidth - $allocatedFlexWidth, 4);

                continue;
            }

            $columnWidth = round(($remainingWidth * $column->flexFactor()) / $totalFlex, 4);
            $columnWidths[] = $columnWidth;
            $allocatedFlexWidth = round($allocatedFlexWidth + $columnWidth, 4);
        }

        return $columnWidths;
    }
}
