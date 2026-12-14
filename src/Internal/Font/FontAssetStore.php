<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use LogicException;

final class FontAssetStore
{
    /** @var array<string, string> */
    private array $pathKeys = [];

    /** @var array<string, TrueTypeFontAsset> */
    private array $fonts = [];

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

    public function snapshot(): FontAssetCollection
    {
        return new FontAssetCollection($this->fonts);
    }

    /**
     * @return list<TrueTypeFontAsset>
     */
    public function fonts(): array
    {
        return array_values($this->fonts);
    }
}
