<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

final readonly class FontAssetReference
{
    public function __construct(
        private string $key
    ) {}

    public function key(): string
    {
        return $this->key;
    }
}
