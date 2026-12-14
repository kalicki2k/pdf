<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

final readonly class FontObjectReference
{
    private function __construct(
        public int $fontObjectId,
        public ?int $cidFontObjectId = null,
        public ?int $fontDescriptorObjectId = null,
        public ?int $fontFileObjectId = null,
        public ?int $toUnicodeObjectId = null
    ) {}

    public static function builtIn(int $fontObjectId, int $toUnicodeObjectId): self
    {
        return new self($fontObjectId, null, null, null, $toUnicodeObjectId);
    }

    public static function embedded(
        int $fontObjectId,
        int $cidFontObjectId,
        int $fontDescriptorObjectId,
        int $fontFileObjectId,
        int $toUnicodeObjectId
    ): self {
        return new self($fontObjectId, $cidFontObjectId, $fontDescriptorObjectId, $fontFileObjectId, $toUnicodeObjectId);
    }
}
