<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class ImageContentBlock implements ContentBlock
{
    private function __construct(
        private string $path,
        private ?ImageBlockOptions $options
    ) {}

    public static function fromPath(string $path, ?ImageBlockOptions $options = null): self
    {
        return new self($path, $options);
    }

    public function path(): string
    {
        return $this->path;
    }

    public function options(): ?ImageBlockOptions
    {
        return $this->options;
    }
}
