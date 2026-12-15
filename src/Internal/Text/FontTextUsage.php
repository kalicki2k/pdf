<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Internal\Font\TrueTypeFontAsset;

final readonly class FontTextUsage
{
    /**
     * @param array<int, list<int>> $codePointsByCodeUnit the code points each code unit of the font shows; a glyph that only a decomposition added, such as the accent of a character the font lacks, stands for none
     * @param list<int> $glyphIds every glyph the font draws, for a font that draws glyphs which show no character of their own
     */
    public function __construct(
        private array $codePointsByCodeUnit,
        private int $codeUnitByteLength,
        private array $glyphIds = []
    ) {}

    /**
     * @return array<int, list<int>>
     */
    public function codePointsByCodeUnit(): array
    {
        return $this->codePointsByCodeUnit;
    }

    /**
     * Every glyph the font draws, which are the code units that show characters unless others were given.
     *
     * @return list<int>
     */
    public function glyphIds(): array
    {
        return $this->glyphIds ?: array_keys($this->codePointsByCodeUnit);
    }

    public function codeUnitByteLength(): int
    {
        return $this->codeUnitByteLength;
    }

    /**
     * The usage with the code units that a subset of the font gives its glyphs.
     */
    public function inSubset(TrueTypeFontAsset $subset): self
    {
        $codePoints = [];

        foreach ($this->codePointsByCodeUnit as $glyphId => $characters) {
            $codePoints[$subset->glyphIdForShapedGlyph($glyphId)] = $characters;
        }

        return new self(
            $codePoints,
            $this->codeUnitByteLength,
            array_map($subset->glyphIdForShapedGlyph(...), $this->glyphIds)
        );
    }
}
