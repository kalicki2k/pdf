<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * One typed source entry for Document::merge().
 */
final readonly class MergeSource
{
    private function __construct(
        private string $kind,
        private ?Document $documentSource,
        private ?string $pdfPath,
        private ?PdfPageSelection $pdfSelection
    ) {}

    public static function document(Document $source): self
    {
        return new self('document', $source, null, null);
    }

    public static function pdf(string $path, ?PdfPageSelection $selection = null): self
    {
        return new self('pdf', null, $path, $selection ?? PdfPageSelection::all());
    }

    /**
     * @internal
     */
    public function isDocument(): bool
    {
        return $this->kind === 'document';
    }

    /**
     * @internal
     */
    public function isPdf(): bool
    {
        return $this->kind === 'pdf';
    }

    /**
     * @internal
     */
    public function documentSource(): ?Document
    {
        return $this->documentSource;
    }

    /**
     * @internal
     */
    public function pdfPath(): ?string
    {
        return $this->pdfPath;
    }

    /**
     * @internal
     */
    public function pdfSelection(): ?PdfPageSelection
    {
        return $this->pdfSelection;
    }
}
