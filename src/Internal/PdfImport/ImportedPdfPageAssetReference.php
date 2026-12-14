<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport;

final readonly class ImportedPdfPageAssetReference
{
    public function __construct(
        private string $key
    ) {}

    public function key(): string
    {
        return $this->key;
    }
}
