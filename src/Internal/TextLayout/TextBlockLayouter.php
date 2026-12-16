<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TextLayout;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\Text\TextPositions;
use Kalle\Pdf\Internal\Text\TextRun;
use Kalle\Pdf\TextAlignment;

final class TextBlockLayouter
{
    public function __construct(
        private readonly TextMeasurer $textMeasurer
    ) {}

    /**
     * @throws UnsupportedTextException
     */
    public function layout(
        string $text,
        float $width,
        FontReference $font,
        float $fontSize,
        float $lineHeight,
        TextAlignment $alignment,
        float $characterSpacing = 0.0
    ): TextBlockLayout {
        if ($text === '') {
            return new TextBlockLayout([], $lineHeight);
        }

        $lines = [];
        $normalizedText = str_replace(["\r\n", "\r"], "\n", $text);

        foreach (explode("\n", $normalizedText) as $paragraph) {
            array_push($lines, ...$this->wrapParagraph($paragraph, $width, $font, $fontSize, $characterSpacing));
        }

        $alignedLines = array_map(
            fn (TextBlockLine $line): TextBlockLine => new TextBlockLine(
                $line->text(),
                $line->width(),
                $this->lineOffset($line, $width, $alignment)
            ),
            $lines
        );

        return new TextBlockLayout($alignedLines, $lineHeight);
    }

    /**
     * A line takes as many words as fit into the width. The paragraph is shaped in one piece, as a layout
     * engine shapes it, and a line is as wide as its part of it, so the kerning between the words counts. A
     * word that is wider than the width on its own is taken apart into as many characters as fit.
     *
     * @return list<TextBlockLine>
     */
    private function wrapParagraph(string $paragraph, float $width, FontReference $font, float $fontSize, float $characterSpacing): array
    {
        if (trim($paragraph, " \t") === '') {
            return [new TextBlockLine('', 0.0, 0.0)];
        }

        $tokens = preg_split('/[ \t]+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false || $tokens === []) {
            return [new TextBlockLine('', 0.0, 0.0)];
        }

        // The words in a row with one space between them, as the lines show them, with the offset of the
        // start and of the end of every word.
        $text = implode(' ', $tokens);
        $count = count($tokens);
        $offsets = [];
        $offset = 0;

        foreach ($tokens as $token) {
            $offsets[] = $offset;
            $offset += strlen($token);
            $offsets[] = $offset;
            ++$offset;
        }

        $positions = $this->positions($text, $font, $fontSize, $offsets);

        // A word that is too wide for a line of its own is taken apart at its characters, which lie between the offsets of the whole text.
        $wide = [];
        $inside = [];

        for ($index = 0; $index < $count; ++$index) {
            if ($positions->widthBetween($offsets[2 * $index], $offsets[2 * $index + 1], $characterSpacing) > $width) {
                $wide[$index] = self::characterOffsets($tokens[$index], $offsets[2 * $index]);
                array_push($inside, ...$wide[$index]);
            }
        }

        if ($wide !== []) {
            $all = [...$offsets, ...$inside];
            sort($all);
            $positions = $this->positions($text, $font, $fontSize, $all);
        }

        $lines = [];

        for ($first = 0; $first < $count; $first = $last + 1) {
            $start = $offsets[2 * $first];

            // The pieces of a word that is too wide take lines of their own up to the last one, behind which the line goes on.
            if (isset($wide[$first])) {
                $pieces = self::pieces($wide[$first], $width, $positions, $characterSpacing);
                $lastPiece = array_pop($pieces);

                foreach ($pieces as [$from, $to]) {
                    $lines[] = new TextBlockLine(substr($text, $from, $to - $from), $positions->widthBetween($from, $to, $characterSpacing), 0.0);
                }

                $start = $lastPiece[0];
            }

            $last = $first;

            while ($last + 1 < $count && $positions->widthBetween($start, $offsets[2 * $last + 3], $characterSpacing) <= $width) {
                ++$last;
            }

            $end = $offsets[2 * $last + 1];
            $lines[] = new TextBlockLine(substr($text, $start, $end - $start), $positions->widthBetween($start, $end, $characterSpacing), 0.0);
        }

        return $lines;
    }

    /**
     * The offsets of the start of every character of a word and of the end of the word, in rising order.
     *
     * @return list<int>
     */
    private static function characterOffsets(string $word, int $start): array
    {
        $offsets = [$start];

        foreach (mb_str_split($word, 1, 'UTF-8') as $character) {
            $start += strlen($character);
            $offsets[] = $start;
        }

        return $offsets;
    }

    /**
     * The pieces of a word that is too wide for the line: as many characters as fit into each, and a
     * character that is too wide on its own as one.
     *
     * @param list<int> $characterOffsets in rising order, the first at the start of the word, the last behind it
     * @param TextPositions $positions of the text the word lies in
     *
     * @return non-empty-list<array{0: int, 1: int}> the offset of the start and of the end of every piece
     */
    private static function pieces(array $characterOffsets, float $width, TextPositions $positions, float $characterSpacing): array
    {
        $pieces = [];
        $start = $characterOffsets[0];
        $count = count($characterOffsets);

        for ($index = 1; $index < $count; ++$index) {
            $behind = $characterOffsets[$index - 1];

            if ($positions->widthBetween($start, $characterOffsets[$index], $characterSpacing) <= $width) {
                continue;
            }

            if ($start < $behind) {
                $pieces[] = [$start, $behind];
            }

            $start = $behind;
        }

        $pieces[] = [$start, $characterOffsets[$count - 1]];

        return $pieces;
    }

    /**
     * @param list<int> $offsets byte offsets into the text, in rising order
     */
    private function positions(string $text, FontReference $font, float $fontSize, array $offsets): TextPositions
    {
        return $this->textMeasurer->positions(new TextRun($text, $font), $fontSize, $offsets);
    }

    private function lineOffset(TextBlockLine $line, float $width, TextAlignment $alignment): float
    {
        if ($line->text() === '') {
            return 0.0;
        }

        return match ($alignment) {
            TextAlignment::Left => 0.0,
            TextAlignment::Center => round(($width - $line->width()) / 2, 4),
            TextAlignment::Right => round($width - $line->width(), 4),
        };
    }
}
