<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport\Syntax;

final readonly class PdfNameValue
{
    public function __construct(
        private string $name
    ) {}

    public function name(): string
    {
        return $this->name;
    }
}
