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

    public function resolvePath(string $path): FontAssetReference
    {
        $resolvedPath = realpath($path);

        if ($resolvedPath !== false && isset($this->pathKeys[$resolvedPath])) {
            return new FontAssetReference($this->pathKeys[$resolvedPath]);
        }

        $font = TrueTypeFontReader::fromPath($path);
        $this->fonts[$font->key] ??= $font;
        $this->pathKeys[$font->path] = $font->key;

        return new FontAssetReference($font->key);
    }

    public function importAsset(TrueTypeFontAsset $font): FontAssetReference
    {
        $this->fonts[$font->key] ??= $font;
        $this->pathKeys[$font->path] = $font->key;

        return new FontAssetReference($font->key);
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
