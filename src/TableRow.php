<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class TableRow
{
    /**
     * @param list<TableCell> $cells
     */
    private function __construct(
        private array $cells
    ) {}

    /**
     * @throws ValidationException
     */
    public static function of(TableCell ...$cells): self
    {
        if ($cells === []) {
            throw new ValidationException('Table rows must contain at least one cell.');
        }

        return new self(array_values($cells));
    }

    /**
     * @return list<TableCell>
     */
    public function cells(): array
    {
        return $this->cells;
    }

    public function cellCount(): int
    {
        return count($this->cells);
    }
}
