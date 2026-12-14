<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport\Syntax;

use Kalle\Pdf\Exception\InvalidPdfException;

final readonly class PdfNumberValue
{
    public function __construct(
        private string $lexeme
    ) {}

    public function lexeme(): string
    {
        return $this->lexeme;
    }

    /**
     * @throws InvalidPdfException
     */
    public function intValue(string $context): int
    {
        if (!preg_match('/^[+-]?\d+$/', $this->lexeme)) {
            throw new InvalidPdfException($context);
        }

        return (int) $this->lexeme;
    }

    public function floatValue(): float
    {
        return (float) $this->lexeme;
    }
}
