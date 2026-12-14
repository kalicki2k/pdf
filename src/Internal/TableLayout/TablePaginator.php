<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TableLayout;

use Kalle\Pdf\Exception\ValidationException;

final class TablePaginator
{
    /**
     * @throws ValidationException
     */
    public function paginate(TableLayout $layout, float $maxHeight): TableFragment
    {
        $headerRow = $layout->headerRow();
        $availableHeight = $maxHeight;

        if ($headerRow !== null) {
            if ($headerRow->height() > ($maxHeight + 0.0001)) {
                throw new ValidationException('Table fragment max height is too small to fit the table header row.');
            }

            $availableHeight = round($availableHeight - $headerRow->height(), 4);
        }

        if ($layout->bodyRows() === []) {
            return new TableFragment($layout->columnWidths(), $headerRow, [], []);
        }

        $renderedRows = [];
        $remainingRows = $layout->bodyRows();

        foreach ($layout->bodyRows() as $index => $row) {
            if ($row->height() <= ($availableHeight + 0.0001)) {
                $renderedRows[] = $row;
                $availableHeight = round($availableHeight - $row->height(), 4);
                $remainingRows = array_slice($layout->bodyRows(), $index + 1);

                continue;
            }

            if ($renderedRows === []) {
                throw new ValidationException('The next table row is too tall to fit into an empty table fragment region.');
            }

            break;
        }

        return new TableFragment($layout->columnWidths(), $headerRow, $renderedRows, $remainingRows);
    }
}
