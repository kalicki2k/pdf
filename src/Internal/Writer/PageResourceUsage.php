<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Internal\Image\ImageAssetReference;
use Kalle\Pdf\Internal\PdfImport\ImportedPdfPageAssetReference;
use Kalle\Pdf\Internal\Text\FontReference;

final class PageResourceUsage
{
    /** @var array<string, FontReference> */
    private array $fonts = [];

    /** @var array<string, ImageAssetReference> */
    private array $images = [];

    /** @var array<string, ImportedPdfPageAssetReference> */
    private array $importedPages = [];

    public function addFont(FontReference $font): void
    {
        $this->fonts[$font->key()] = $font;
    }

    public function addImage(ImageAssetReference $image): void
    {
        $this->images[$image->key()] = $image;
    }

    public function addImportedPage(ImportedPdfPageAssetReference $page): void
    {
        $this->importedPages[$page->key()] = $page;
    }

    /**
     * @return list<FontReference>
     */
    public function fonts(): array
    {
        return array_values($this->fonts);
    }

    /**
     * @return list<ImageAssetReference>
     */
    public function images(): array
    {
        return array_values($this->images);
    }

    /**
     * @return list<ImportedPdfPageAssetReference>
     */
    public function importedPages(): array
    {
        return array_values($this->importedPages);
    }
}
