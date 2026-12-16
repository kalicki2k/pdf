<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use LogicException;

final readonly class TrueTypeFontAsset
{
    /**
     * @param array{0:int,1:int,2:int,3:int} $fontBBox
     * @param list<float> $widthsByGlyphId the advance widths in thousandths of the em, not rounded
     * @param array<int, int> $glyphIdByCodePoint the glyph of every character the font shows; one outside its character ranges is left out
     * @param null|array{ascent:int, descent:int, lineGap:int} $hheaLineMetrics the line metrics of the `hhea` table, per 1000 em
     * @param null|array{ascent:int, descent:int, lineGap:int} $typoLineMetrics the line metrics the font declares for typography in its `OS/2` table
     * @param null|array{ascent:int, descent:int, lineGap:int} $winLineMetrics the line metrics the font declares for Windows in its `OS/2` table
     * @param null|TrueTypeFontAsset $shapingSource the font a subset was built from, whose layout tables shape the text
     * @param array<int, int> $subsetGlyphIdByOriginalGlyphId
     */
    public function __construct(
        public string $key,
        public string $path,
        public string $data,
        public string $postScriptName,
        public array $fontBBox,
        public int $ascent,
        public int $descent,
        public int $capHeight,
        public int $lineGap,
        public ?array $hheaLineMetrics,
        public ?array $typoLineMetrics,
        public ?array $winLineMetrics,
        public ?int $xHeight,
        public int $underlinePosition,
        public int $underlineThickness,
        public int $strikeoutPosition,
        public int $strikeoutThickness,
        public float $italicAngle,
        public int $flags,
        public int $stemV,
        public float $missingWidth,
        public array $widthsByGlyphId,
        public array $glyphIdByCodePoint,
        private ?TrueTypeFontAsset $shapingSource = null,
        private array $subsetGlyphIdByOriginalGlyphId = [],
        public ?CharacterRanges $characterRanges = null
    ) {}

    public function supportsCodePoint(int $codePoint): bool
    {
        return isset($this->glyphIdByCodePoint[$codePoint]);
    }

    /**
     * Whether the font has a glyph for a character; a missing one maps to glyph 0.
     */
    public function hasGlyph(int $codePoint): bool
    {
        return $this->glyphIdForCodePoint($codePoint) !== 0;
    }

    public function glyphIdForCodePoint(int $codePoint): int
    {
        return $this->glyphIdByCodePoint[$codePoint] ?? 0;
    }

    /**
     * The advance width of a glyph in thousandths of the em, not rounded, so that text is measured and drawn
     * as a layout engine does it.
     */
    public function widthForGlyphId(int $glyphId): float
    {
        return $this->widthsByGlyphId[$glyphId] ?? $this->missingWidth;
    }

    /**
     * The font whose glyph ids a shaper works with: the font itself, or for a subset the font it was built from.
     */
    public function shapingFont(): self
    {
        return $this->shapingSource ?? $this;
    }

    /**
     * Translates a glyph id that the shaping font produced into the id of this font, which is the same id
     * unless this font is a subset.
     */
    public function glyphIdForShapedGlyph(int $glyphId): int
    {
        if ($this->shapingSource === null) {
            return $glyphId;
        }

        $subsetGlyphId = $this->subsetGlyphIdByOriginalGlyphId[$glyphId] ?? null;

        if ($subsetGlyphId === null) {
            throw new LogicException(sprintf('Glyph %d of font "%s" is not part of the embedded subset.', $glyphId, $this->key));
        }

        return $subsetGlyphId;
    }
}
