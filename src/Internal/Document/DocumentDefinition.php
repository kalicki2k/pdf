<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Document;

use Kalle\Pdf\Internal\Font\FontAssetCollection;
use Kalle\Pdf\Internal\Image\ImageAssetCollection;
use Kalle\Pdf\Internal\Metadata\DocumentMetadata;
use Kalle\Pdf\Internal\Navigation\OutlineItemDefinition;
use Kalle\Pdf\Internal\PdfImport\ImportedPdfPageAssetCollection;

final readonly class DocumentDefinition
{
    /**
     * @param list<PageDefinition> $pages
     * @param list<OutlineItemDefinition> $outlines
     */
    public function __construct(
        private array $pages,
        private DocumentMetadata $metadata,
        private ImageAssetCollection $imageAssets,
        private FontAssetCollection $fontAssets,
        private ImportedPdfPageAssetCollection $importedPdfAssets,
        private array $outlines
    ) {}

    /**
     * @return list<PageDefinition>
     */
    public function pages(): array
    {
        return $this->pages;
    }

    public function metadata(): DocumentMetadata
    {
        return $this->metadata;
    }

    public function imageAssets(): ImageAssetCollection
    {
        return $this->imageAssets;
    }

    public function fontAssets(): FontAssetCollection
    {
        return $this->fontAssets;
    }

    public function importedPdfAssets(): ImportedPdfPageAssetCollection
    {
        return $this->importedPdfAssets;
    }

    /**
     * @return list<OutlineItemDefinition>
     */
    public function outlines(): array
    {
        return $this->outlines;
    }
}
