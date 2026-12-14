<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use LogicException;

final readonly class FontAssetCollection
{
    /**
     * @param array<string, TrueTypeFontAsset> $fonts
     */
    public function __construct(
        private array $fonts
    ) {}

    public static function empty(): self
    {
        return new self([]);
    }

    public function fontFor(FontAssetReference $reference): TrueTypeFontAsset
    {
        $font = $this->fonts[$reference->key()] ?? null;

        if ($font === null) {
            throw new LogicException(sprintf('Font asset "%s" is not available in this collection.', $reference->key()));
        }

        return $font;
    }

    /**
     * @return list<TrueTypeFontAsset>
     */
    public function fonts(): array
    {
        return array_values($this->fonts);
    }
}
