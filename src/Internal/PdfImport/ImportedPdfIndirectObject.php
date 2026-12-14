<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport;

final readonly class ImportedPdfIndirectObject
{
    public function __construct(
        private int $objectId,
        private mixed $value,
        private ?string $streamData = null
    ) {}

    public function objectId(): int
    {
        return $this->objectId;
    }

    public function value(): mixed
    {
        return $this->value;
    }

    public function streamData(): ?string
    {
        return $this->streamData;
    }

    public function isStream(): bool
    {
        return $this->streamData !== null;
    }
}
