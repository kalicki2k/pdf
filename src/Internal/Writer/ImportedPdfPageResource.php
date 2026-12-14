<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Internal\PdfImport\ImportedPdfPageAssetReference;

final readonly class ImportedPdfPageResource
{
    public function __construct(
        public ImportedPdfPageAssetReference $asset,
        public string $resourceName
    ) {}
}
