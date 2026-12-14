<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class TextContentBlock implements ContentBlock
{
    private function __construct(
        private string $text,
        private ?TextBlockOptions $options
    ) {}

    public static function of(string $text, ?TextBlockOptions $options = null): self
    {
        return new self($text, $options);
    }

    public function text(): string
    {
        return $this->text;
    }

    public function options(): ?TextBlockOptions
    {
        return $this->options;
    }
}
