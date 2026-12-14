<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport;

use LogicException;

final class ImportedPdfPageAssetStore
{
    /** @var array<string, ImportedPdfPageAsset> */
    private array $pages = [];

    public function importAsset(ImportedPdfPageAsset $page): ImportedPdfPageAssetReference
    {
        $this->pages[$page->key()] ??= $page;

        return new ImportedPdfPageAssetReference($page->key());
    }

    public function pageFor(ImportedPdfPageAssetReference $reference): ImportedPdfPageAsset
    {
        $page = $this->pages[$reference->key()] ?? null;

        if ($page === null) {
            throw new LogicException(sprintf(
                'Imported PDF page asset "%s" is not available in this store.',
                $reference->key()
            ));
        }

        return $page;
    }

    public function snapshot(): ImportedPdfPageAssetCollection
    {
        return new ImportedPdfPageAssetCollection($this->pages);
    }
}
