<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

/**
 * One glyph of a shaped text run and the code points it stands for: one for a plain character, several for
 * a ligature. The adjustments are per 1000 em, in the units of the font metrics, and not rounded.
 */
final readonly class ShapedGlyph
{
    /**
     * @param list<int> $codePoints
     * @param float $kerning change of the advance, applied after this glyph
     * @param float $offset horizontal shift of this glyph alone
     */
    public function __construct(
        public int $glyphId,
        public array $codePoints,
        public float $kerning,
        public float $offset
    ) {}
}
