<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\UnsupportedTextBehavior;
use LogicException;

final class FontAssetStore
{
    /** @var array<string, string> */
    private array $pathKeys = [];

    /** @var array<string, TrueTypeFontAsset> */
    private array $fonts = [];

    /** @var list<FontAssetReference> */
    private array $fallbackFonts = [];

    private UnsupportedTextBehavior $unsupportedTextBehavior = UnsupportedTextBehavior::Fail;

    public function resolvePath(string $path, ?CharacterRanges $characterRanges = null): FontAssetReference
    {
        $resolvedPath = realpath($path);

        if ($resolvedPath !== false && isset($this->pathKeys[$this->registrationKey($resolvedPath, $characterRanges)])) {
            return new FontAssetReference($this->pathKeys[$this->registrationKey($resolvedPath, $characterRanges)]);
        }

        $font = TrueTypeFontReader::fromPath($path, $characterRanges);
        $this->fonts[$font->key] ??= $font;
        $this->pathKeys[$this->registrationKey($font->path, $font->characterRanges)] = $font->key;

        return new FontAssetReference($font->key);
    }

    public function importAsset(TrueTypeFontAsset $font): FontAssetReference
    {
        $this->fonts[$font->key] ??= $font;
        $this->pathKeys[$this->registrationKey($font->path, $font->characterRanges)] = $font->key;

        return new FontAssetReference($font->key);
    }

    /**
     * A file is registered under its path and its character ranges: under other ranges it shows other
     * characters and is another font.
     */
    private function registrationKey(string $path, ?CharacterRanges $characterRanges): string
    {
        return $path . "\0" . $characterRanges?->key();
    }

    public function fontFor(FontAssetReference $reference): TrueTypeFontAsset
    {
        $font = $this->fonts[$reference->key()] ?? null;

        if ($font === null) {
            throw new LogicException(sprintf('Font asset "%s" is not available in this store.', $reference->key()));
        }

        return $font;
    }

    /**
     * Appends a font to the ordered fallback chain unless it is already part of it.
     */
    public function addFallbackFont(FontAssetReference $reference): void
    {
        foreach ($this->fallbackFonts as $fallbackFont) {
            if ($fallbackFont->key() === $reference->key()) {
                return;
            }
        }

        $this->fallbackFonts[] = $reference;
    }

    /**
     * @return list<FontAssetReference>
     */
    public function fallbackFonts(): array
    {
        return $this->fallbackFonts;
    }

    public function setUnsupportedTextBehavior(UnsupportedTextBehavior $unsupportedTextBehavior): void
    {
        $this->unsupportedTextBehavior = $unsupportedTextBehavior;
    }

    public function unsupportedTextBehavior(): UnsupportedTextBehavior
    {
        return $this->unsupportedTextBehavior;
    }

    public function snapshot(): FontAssetCollection
    {
        return new FontAssetCollection($this->fonts, $this->fallbackFonts, $this->unsupportedTextBehavior);
    }

    /**
     * @return list<TrueTypeFontAsset>
     */
    public function fonts(): array
    {
        return array_values($this->fonts);
    }
}
