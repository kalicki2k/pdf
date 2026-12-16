<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

/**
 * Where offsets of a text lie within its width when the text is shaped in one piece, as a layout engine
 * shapes a paragraph. The width between two offsets is the width of the piece of text between them, with the
 * kerning and the ligatures at its ends as the whole text shapes them.
 */
final readonly class TextPositions
{
    /**
     * @param array<int, float> $widths by offset into the text, in thousandths of the font size, without character spacing
     * @param array<int, int> $codeUnits by offset into the text
     */
    public function __construct(
        private float $fontSize,
        private array $widths,
        private array $codeUnits,
    ) {}

    /**
     * The width in points of the text from one offset to the other. Character spacing lies between the code
     * units of the piece only, so the width never includes spacing behind the last one.
     */
    public function widthBetween(int $from, int $to, float $characterSpacing = 0.0): float
    {
        $units = $this->codeUnits[$to] - $this->codeUnits[$from];
        $width = ($this->widths[$to] - $this->widths[$from]) / 1000 * $this->fontSize;

        if ($units > 1 && $characterSpacing !== 0.0) {
            $width += $characterSpacing * ($units - 1);
        }

        return round($width, 4);
    }
}
