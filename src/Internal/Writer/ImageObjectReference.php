<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

final readonly class ImageObjectReference
{
    private function __construct(
        public int $imageObjectId,
        public ?int $softMaskObjectId
    ) {}

    public static function plain(int $imageObjectId): self
    {
        return new self($imageObjectId, null);
    }

    public static function withSoftMask(int $imageObjectId, int $softMaskObjectId): self
    {
        return new self($imageObjectId, $softMaskObjectId);
    }
}
