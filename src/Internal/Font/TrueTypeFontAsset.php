<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

final readonly class TrueTypeFontAsset
{
    /**
     * @param array{0:int,1:int,2:int,3:int} $fontBBox
     * @param list<int> $widthsByGlyphId
     * @param array<int, int> $glyphIdByCodePoint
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
        public ?int $xHeight,
        public int $underlinePosition,
        public int $underlineThickness,
        public int $strikeoutPosition,
        public int $strikeoutThickness,
        public float $italicAngle,
        public int $flags,
        public int $stemV,
        public int $missingWidth,
        public array $widthsByGlyphId,
        public array $glyphIdByCodePoint
    ) {}

    public function supportsCodePoint(int $codePoint): bool
    {
        return isset($this->glyphIdByCodePoint[$codePoint]);
    }

    public function glyphIdForCodePoint(int $codePoint): int
    {
        return $this->glyphIdByCodePoint[$codePoint] ?? 0;
    }

    public function widthForGlyphId(int $glyphId): int
    {
        return $this->widthsByGlyphId[$glyphId] ?? $this->missingWidth;
    }
}
