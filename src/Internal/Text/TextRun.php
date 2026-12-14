<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

final readonly class TextRun
{
    public function __construct(
        private string $text,
        private FontReference $font
    ) {}

    public function text(): string
    {
        return $this->text;
    }

    public function font(): FontReference
    {
        return $this->font;
    }
}
