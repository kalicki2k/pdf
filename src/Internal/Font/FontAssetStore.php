<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;
use Kalle\Pdf\UnsupportedTextBehavior;
use LogicException;

final class FontAssetStore
{
    /** @var array<string, string> */
    private array $pathKeys = [];

    /** @var array<string, TrueTypeFontAsset> */
    private array $fonts = [];

    /** @var array<string, string> the bytes of each font file by its path, read once for all instances of a variable font */
    private array $files = [];

    /** @var list<FontAssetReference> */
    private array $fallbackFonts = [];

    private UnsupportedTextBehavior $unsupportedTextBehavior = UnsupportedTextBehavior::Fail;

    /** @var array<string, array<string, array{minimum:float, default:float, maximum:float, hidden:bool}>> the variation axes of each file by its path */
    private array $variationAxes = [];

    /**
     * A file at the location that the values on its axes name, see {@see TrueTypeFontReader::fromData()}.
     */
    public function resolvePath(string $path, ?CharacterRanges $characterRanges = null, ?VariationAxisValues $axisValues = null): FontAssetReference
    {
        $resolvedPath = realpath($path);
        $registration = $resolvedPath === false ? null : $this->registrationKey($resolvedPath, $characterRanges, $axisValues);

        if ($registration !== null && isset($this->pathKeys[$registration])) {
            return new FontAssetReference($this->pathKeys[$registration]);
        }

        $font = $this->read($path, $characterRanges, $axisValues);
        $this->fonts[$font->key] ??= $font;
        $this->pathKeys[$this->registrationKey($font->path, $font->characterRanges, $axisValues)] = $font->key;

        return new FontAssetReference($font->key);
    }

    /**
     * @throws InvalidFontException
     */
    private function read(string $path, ?CharacterRanges $characterRanges, ?VariationAxisValues $axisValues): TrueTypeFontAsset
    {
        $resolvedPath = realpath($path);

        if ($resolvedPath === false || !is_file($resolvedPath)) {
            throw new InvalidFontException(sprintf('Font file not found: "%s".', $path));
        }

        // The file is read once; every instance of a variable font is cut from the same bytes in memory.
        $data = $this->files[$resolvedPath] ?? file_get_contents($resolvedPath);

        if ($data === false) {
            throw new InvalidFontException(sprintf('Unable to read font file: "%s".', $resolvedPath));
        }

        $this->files[$resolvedPath] = $data;

        return TrueTypeFontReader::fromData($resolvedPath, $data, $characterRanges, $axisValues?->values() ?? []);
    }

    public function importAsset(TrueTypeFontAsset $font): FontAssetReference
    {
        $this->fonts[$font->key] ??= $font;
        $this->pathKeys[$this->registrationKey(
            $font->path,
            $font->characterRanges,
            $font->instance === null ? null : VariationAxisValues::ofValues($font->instance->location()->axisValues())
        )] = $font->key;

        return new FontAssetReference($font->key);
    }

    /**
     * The variation axes of a registered font, by tag; a font that is not variable has none.
     *
     * @return array<string, array{minimum:float, default:float, maximum:float, hidden:bool}>
     */
    public function variationAxesOf(TrueTypeFontAsset $font): array
    {
        $path = $font->shapingFont()->path;

        if (!isset($this->variationAxes[$path])) {
            $axes = VariationAxes::load(OpenTypeReader::forFont($font->shapingFont()->data));
            $this->variationAxes[$path] = $axes?->describe() ?? [];
        }

        return $this->variationAxes[$path];
    }

    /**
     * A file is registered under its path, its character ranges and the values on its axes: under other
     * ranges it shows other characters, and at other values it is another font.
     *
     */
    private function registrationKey(string $path, ?CharacterRanges $characterRanges, ?VariationAxisValues $axisValues): string
    {
        return $path . "\0" . $characterRanges?->key() . "\0" . $axisValues?->key();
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
