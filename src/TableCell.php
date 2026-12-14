<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class TableCell
{
    private function __construct(
        private string $text
    ) {}

    public static function text(string $text): self
    {
        return new self($text);
    }

    public function textValue(): string
    {
        return $this->text;
    }
}
