<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\UnsupportedTextBehavior;
use LogicException;

/**
 * Immutable document-level font snapshot: the available assets plus the ordered fallback fonts
 * and the behaviour for characters that no font covers.
 */
final readonly class FontAssetCollection
{
    /**
     * @param array<string, TrueTypeFontAsset> $fonts
     * @param list<FontAssetReference> $fallbackFonts
     */
    public function __construct(
        private array $fonts,
        private array $fallbackFonts = [],
        private UnsupportedTextBehavior $unsupportedTextBehavior = UnsupportedTextBehavior::Fail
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

    /**
     * @return list<FontAssetReference>
     */
    public function fallbackFonts(): array
    {
        return $this->fallbackFonts;
    }

    public function unsupportedTextBehavior(): UnsupportedTextBehavior
    {
        return $this->unsupportedTextBehavior;
    }
}
