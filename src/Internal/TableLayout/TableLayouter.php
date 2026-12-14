<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TableLayout;

use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayout;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayouter;
use Kalle\Pdf\Internal\TextLayout\TextBlockLine;
use Kalle\Pdf\Padding;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableRow;
use Kalle\Pdf\TextBlockOptions;

final readonly class TableLayouter
{
    public function __construct(
        private TextBlockLayouter $textBlockLayouter,
        private ColumnWidthResolver $columnWidthResolver = new ColumnWidthResolver()
    ) {}

    /**
     * @throws ValidationException
     */
    public function layout(
        Table $table,
        float $width,
        TextBlockOptions $headerCellOptions,
        TextBlockOptions $bodyCellOptions
    ): TableLayout {
        $columnWidths = $this->columnWidths($table, $width);
        $headerRow = $table->header() !== null
            ? $this->layoutRow($table->header(), $columnWidths, $headerCellOptions)
            : null;

        $bodyRows = array_map(
            fn (TableRow $row): TableRowLayout => $this->layoutRow($row, $columnWidths, $bodyCellOptions),
            $table->rows()
        );

        return new TableLayout($columnWidths, $headerRow, $bodyRows);
    }

    /**
     * @return list<float>
     */
    private function columnWidths(Table $table, float $width): array
    {
        return $this->columnWidthResolver->resolve($table->columns(), $width);
    }

    /**
     * @param list<float> $columnWidths
     *
     * @throws ValidationException
     */
    private function layoutRow(TableRow $row, array $columnWidths, TextBlockOptions $cellOptions): TableRowLayout
    {
        $cells = [];
        $rowHeight = 0.0;
        $padding = $cellOptions->padding() ?? Padding::zero();

        foreach ($row->cells() as $index => $cell) {
            $contentWidth = round($columnWidths[$index] - $padding->horizontal(), 4);

            if ($contentWidth <= 0.0) {
                throw new ValidationException('Table column width must remain positive after applying cell padding.');
            }

            $textLayout = $this->layoutCellText($cell->textValue(), $contentWidth, $cellOptions);
            $outerHeight = round($textLayout->height() + $padding->vertical(), 4);
            $rowHeight = max($rowHeight, $outerHeight);
            $cells[] = new TableCellLayout(
                $cell->textValue(),
                $cellOptions,
                $columnWidths[$index],
                $contentWidth,
                $textLayout,
                $outerHeight
            );
        }

        return new TableRowLayout($cells, round($rowHeight, 4));
    }

    private function layoutCellText(string $text, float $contentWidth, TextBlockOptions $cellOptions): TextBlockLayout
    {
        $lineHeight = $cellOptions->lineHeight() ?? round($cellOptions->fontSize() * 1.2, 4);

        if ($text === '') {
            return new TextBlockLayout([new TextBlockLine('', 0.0, 0.0)], $lineHeight);
        }

        return $this->textBlockLayouter->layout(
            $text,
            $contentWidth,
            $cellOptions->font()?->reference() ?? FontReference::helvetica(),
            $cellOptions->fontSize(),
            $lineHeight,
            $cellOptions->alignment(),
            $cellOptions->characterSpacing()
        );
    }
}
