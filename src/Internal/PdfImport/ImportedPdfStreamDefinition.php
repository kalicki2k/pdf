<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport;

use Kalle\Pdf\Internal\PdfImport\Syntax\PdfDictionaryValue;

final readonly class ImportedPdfStreamDefinition
{
    public function __construct(
        private PdfDictionaryValue $dictionary,
        private string $data
    ) {}

    public function dictionary(): PdfDictionaryValue
    {
        return $this->dictionary;
    }

    public function data(): string
    {
        return $this->data;
    }
}
