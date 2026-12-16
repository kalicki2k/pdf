<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Internal\Font\FontAssetCollection;

final class FontMetricsResolver
{
    /** @var array<string, FontMetrics> */
    private array $resolved = [];

    public function __construct(
        private readonly FontAssetCollection $fontAssets
    ) {}

    public function resolve(FontReference $font): FontMetrics
    {
        if (isset($this->resolved[$font->key()])) {
            return $this->resolved[$font->key()];
        }

        if ($font->isBuiltIn()) {
            return $this->resolved[$font->key()] = BuiltInFontMetrics::for($font->baseFont());
        }

        $embeddedFont = $this->fontAssets->fontFor($font->embeddedFont());

        return $this->resolved[$font->key()] = new FontMetrics(
            $embeddedFont->widthsByGlyphId,
            $embeddedFont->missingWidth,
            $embeddedFont->ascent,
            $embeddedFont->descent,
            $embeddedFont->lineGap,
            $embeddedFont->capHeight,
            $embeddedFont->xHeight,
            $embeddedFont->underlinePosition,
            $embeddedFont->underlineThickness,
            $embeddedFont->strikeoutPosition,
            $embeddedFont->strikeoutThickness,
            $embeddedFont->hheaLineMetrics,
            $embeddedFont->typoLineMetrics,
            $embeddedFont->winLineMetrics,
            // The widths of an instance of a variable font are worked out glyph by glyph, for those a text shows.
            $embeddedFont->instance === null ? null : static fn (int $glyphId): float => $embeddedFont->widthForGlyphId($glyphId)
        );
    }
}
