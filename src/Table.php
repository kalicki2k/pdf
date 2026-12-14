<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class Table
{
    /**
     * @param list<TableColumn> $columns
     * @param list<TableRow> $rows
     */
    private function __construct(
        private array $columns,
        private ?TableRow $header,
        private array $rows
    ) {}

    /**
     * @throws ValidationException
     */
    public static function withColumns(TableColumn ...$columns): self
    {
        if ($columns === []) {
            throw new ValidationException('Tables must define at least one column.');
        }

        return new self(array_values($columns), null, []);
    }

    /**
     * @throws ValidationException
     */
    public function withHeader(TableRow $header): self
    {
        $this->assertMatchesColumnCount($header);

        return new self($this->columns, $header, $this->rows);
    }

    /**
     * @throws ValidationException
     */
    public function withRows(TableRow ...$rows): self
    {
        foreach ($rows as $row) {
            $this->assertMatchesColumnCount($row);
        }

        return new self($this->columns, $this->header, array_values($rows));
    }

    /**
     * @return list<TableColumn>
     */
    public function columns(): array
    {
        return $this->columns;
    }

    public function header(): ?TableRow
    {
        return $this->header;
    }

    /**
     * @return list<TableRow>
     */
    public function rows(): array
    {
        return $this->rows;
    }

    public function columnCount(): int
    {
        return count($this->columns);
    }

    private function assertMatchesColumnCount(TableRow $row): void
    {
        if ($row->cellCount() !== $this->columnCount()) {
            throw new ValidationException('Table row cell count must match the defined column count.');
        }
    }
}
