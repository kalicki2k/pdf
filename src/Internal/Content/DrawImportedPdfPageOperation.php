<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Content;

use Kalle\Pdf\Internal\PdfImport\ImportedPdfPageAssetReference;

final readonly class DrawImportedPdfPageOperation implements PageOperation
{
    public function __construct(
        private ImportedPdfPageAssetReference $page
    ) {}

    public function page(): ImportedPdfPageAssetReference
    {
        return $this->page;
    }
}
