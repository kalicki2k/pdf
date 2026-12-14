<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableCell;
use Kalle\Pdf\TableColumn;
use Kalle\Pdf\TableRow;
use PHPUnit\Framework\TestCase;

final class TableTest extends TestCase
{
    public function testTableRequiresAtLeastOneColumn(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Tables must define at least one column.');

        Table::withColumns();
    }

    public function testTableColumnRequiresPositiveFlex(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Table column flex must be a positive finite number.');

        TableColumn::flex(0.0);
    }

    public function testTableColumnRequiresPositiveFixedWidth(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Table column width must be a positive finite number.');

        TableColumn::fixed(0.0);
    }

    public function testTableRowRequiresAtLeastOneCell(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Table rows must contain at least one cell.');

        TableRow::of();
    }

    public function testTableRejectsHeaderCellCountMismatches(): void
    {
        $table = Table::withColumns(TableColumn::flex(1), TableColumn::flex(1));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Table row cell count must match the defined column count.');

        $table->withHeader(TableRow::of(TableCell::text('Only one')));
    }

    public function testTableRejectsBodyRowCellCountMismatches(): void
    {
        $table = Table::withColumns(TableColumn::flex(1), TableColumn::flex(1));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Table row cell count must match the defined column count.');

        $table->withRows(TableRow::of(TableCell::text('Only one')));
    }

    public function testDrawTableRejectsEmptyTablesWithoutHeaderOrRows(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Tables must contain at least a header row or one body row.');

        $page->drawTable(
            Table::withColumns(TableColumn::flex(1), TableColumn::flex(1)),
            50,
            760,
            200
        );
    }
}
