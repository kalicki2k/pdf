<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class TableContentBlock implements ContentBlock
{
    private function __construct(
        private Table $table,
        private ?TableOptions $options
    ) {}

    public static function of(Table $table, ?TableOptions $options = null): self
    {
        return new self($table, $options);
    }

    public function table(): Table
    {
        return $this->table;
    }

    public function options(): ?TableOptions
    {
        return $this->options;
    }
}
