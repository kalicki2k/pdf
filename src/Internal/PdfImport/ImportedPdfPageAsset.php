<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport;

use Kalle\Pdf\Internal\PdfImport\Syntax\PdfDictionaryValue;
use Kalle\Pdf\PageSize;

final readonly class ImportedPdfPageAsset
{
    /**
     * @param list<ImportedPdfStreamDefinition> $contentStreams
     * @param array<int, ImportedPdfIndirectObject> $dependentObjects
     */
    public function __construct(
        private string $key,
        private string $path,
        private int $pageNumber,
        private PageSize $size,
        private float $mediaBoxLeft,
        private float $mediaBoxBottom,
        private ?PdfDictionaryValue $resources,
        private array $contentStreams,
        private array $dependentObjects
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function pageNumber(): int
    {
        return $this->pageNumber;
    }

    public function size(): PageSize
    {
        return $this->size;
    }

    public function mediaBoxLeft(): float
    {
        return $this->mediaBoxLeft;
    }

    public function mediaBoxBottom(): float
    {
        return $this->mediaBoxBottom;
    }

    public function resources(): ?PdfDictionaryValue
    {
        return $this->resources;
    }

    /**
     * @return list<ImportedPdfStreamDefinition>
     */
    public function contentStreams(): array
    {
        return $this->contentStreams;
    }

    /**
     * @return array<int, ImportedPdfIndirectObject>
     */
    public function dependentObjects(): array
    {
        return $this->dependentObjects;
    }
}
