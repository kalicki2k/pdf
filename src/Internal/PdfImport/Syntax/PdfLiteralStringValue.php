<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport\Syntax;

final readonly class PdfLiteralStringValue
{
    public function __construct(
        private string $rawLexeme
    ) {}

    public function rawLexeme(): string
    {
        return $this->rawLexeme;
    }
}
