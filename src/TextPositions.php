<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * Where the characters of a text lie within its width when the text is shaped in one piece, as a layout
 * engine shapes a paragraph.
 *
 * The positions belong to byte offsets into the UTF-8 text: its start, the place behind every character and
 * its end. The width between two of them is that of the piece of text in between, with the kerning and the
 * ligatures at its ends as the whole text shapes them. A consumer that breaks a text into lines measures it
 * once and reads the width of every piece out of the positions.
 */
final readonly class TextPositions
{
    /**
     * @internal The library states the widths per 1000 em; consumers get the positions from `Document::measureTextPositions()`.
     *
     * @param array<int, float> $widths by byte offset into the text, per 1000 em, without character spacing
     * @param array<int, int> $codeUnits by byte offset into the text
     */
    public function __construct(
        private float $fontSize,
        private array $widths,
        private array $codeUnits,
        private float $characterSpacing = 0.0,
    ) {}

    /**
     * The byte offsets the positions name, in rising order: the start of the text, the place behind every
     * character and its end.
     *
     * @return list<int>
     */
    public function offsets(): array
    {
        return array_keys($this->widths);
    }

    /**
     * The width in PDF points of the text from its start up to an offset.
     *
     * @throws ValidationException
     */
    public function widthAt(int $offset): float
    {
        return $this->widthBetween(0, $offset);
    }

    /**
     * The width in PDF points of the text between two offsets. Character spacing lies between the characters
     * of the piece only, so the width never includes spacing behind the last one.
     *
     * @param null|float $characterSpacing in PDF points; the spacing of the measurement when none is given
     *
     * @throws ValidationException
     */
    public function widthBetween(int $from, int $to, ?float $characterSpacing = null): float
    {
        if ($from > $to || !isset($this->codeUnits[$from], $this->codeUnits[$to])) {
            throw new ValidationException('The offsets must be two of the named offsets of the text, the first not behind the second.');
        }

        if ($from === $to) {
            return 0.0;
        }

        $spacing = $characterSpacing ?? $this->characterSpacing;
        $units = $this->codeUnits[$to] - $this->codeUnits[$from];
        $width = ($this->widths[$to] - $this->widths[$from]) / 1000 * $this->fontSize;

        if ($units > 1 && $spacing !== 0.0) {
            $width += $spacing * ($units - 1);
        }

        return round($width, 4);
    }
}
