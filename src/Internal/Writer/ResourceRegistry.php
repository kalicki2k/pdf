<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Internal\Image\ImageAssetReference;
use Kalle\Pdf\Internal\PdfImport\ImportedPdfPageAssetReference;
use Kalle\Pdf\Internal\Text\FontReference;
use LogicException;

final class ResourceRegistry
{
    /** @var array<string, FontResource> */
    private array $fonts = [];

    /** @var array<string, ImageResource> */
    private array $images = [];

    /** @var array<string, ImportedPdfPageResource> */
    private array $importedPages = [];

    public function registerFont(FontReference $font): void
    {
        if (isset($this->fonts[$font->key()])) {
            return;
        }

        $this->fonts[$font->key()] = new FontResource($font, 'F' . (count($this->fonts) + 1));
    }

    public function fontResourceName(FontReference $font): string
    {
        $resource = $this->fonts[$font->key()] ?? null;

        if ($resource === null) {
            throw new LogicException(sprintf('Font "%s" has not been registered.', $font->key()));
        }

        return $resource->resourceName;
    }

    public function registerImage(ImageAssetReference $image): void
    {
        if (isset($this->images[$image->key()])) {
            return;
        }

        $this->images[$image->key()] = new ImageResource($image, 'Im' . (count($this->images) + 1));
    }

    public function imageResourceName(ImageAssetReference $image): string
    {
        $resource = $this->images[$image->key()] ?? null;

        if ($resource === null) {
            throw new LogicException(sprintf('Image asset "%s" has not been registered.', $image->key()));
        }

        return $resource->resourceName;
    }

    public function registerImportedPage(ImportedPdfPageAssetReference $page): void
    {
        if (isset($this->importedPages[$page->key()])) {
            return;
        }

        $this->importedPages[$page->key()] = new ImportedPdfPageResource(
            $page,
            'XP' . (count($this->importedPages) + 1)
        );
    }

    public function importedPageResourceName(ImportedPdfPageAssetReference $page): string
    {
        $resource = $this->importedPages[$page->key()] ?? null;

        if ($resource === null) {
            throw new LogicException(sprintf(
                'Imported PDF page asset "%s" has not been registered.',
                $page->key()
            ));
        }

        return $resource->resourceName;
    }

    /**
     * @return list<FontResource>
     */
    public function fonts(): array
    {
        return array_values($this->fonts);
    }

    /**
     * @return list<ImageResource>
     */
    public function images(): array
    {
        return array_values($this->images);
    }

    /**
     * @return list<ImportedPdfPageResource>
     */
    public function importedPages(): array
    {
        return array_values($this->importedPages);
    }
}
