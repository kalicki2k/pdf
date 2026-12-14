<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport\Syntax;

final readonly class PdfIndirectReferenceValue
{
    public function __construct(
        private int $objectId,
        private int $generation
    ) {}

    public function objectId(): int
    {
        return $this->objectId;
    }

    public function generation(): int
    {
        return $this->generation;
    }
}
