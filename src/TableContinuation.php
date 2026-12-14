<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Internal\TableLayout\TableLayout;

final readonly class TableContinuation
{
    /**
     * @internal
     */
    public function __construct(
        private TableLayout $layout
    ) {}

    public function remainingRowCount(): int
    {
        return count($this->layout->bodyRows());
    }

    /**
     * @internal
     */
    public function layout(): TableLayout
    {
        return $this->layout;
    }
}
