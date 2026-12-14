<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport;

use LogicException;

final readonly class ImportedPdfPageAssetCollection
{
    /**
     * @param array<string, ImportedPdfPageAsset> $pages
     */
    public function __construct(
        private array $pages
    ) {}

    public static function empty(): self
    {
        return new self([]);
    }

    public function pageFor(ImportedPdfPageAssetReference $reference): ImportedPdfPageAsset
    {
        $page = $this->pages[$reference->key()] ?? null;

        if ($page === null) {
            throw new LogicException(sprintf(
                'Imported PDF page asset "%s" is not available in this collection.',
                $reference->key()
            ));
        }

        return $page;
    }

    /**
     * @return list<ImportedPdfPageAsset>
     */
    public function pages(): array
    {
        return array_values($this->pages);
    }
}
