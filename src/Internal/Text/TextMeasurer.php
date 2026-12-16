<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Internal\Font\FontAssetCollection;
use Kalle\Pdf\TextPositions;
use LogicException;

final class TextMeasurer
{
    private TextEncoder $textEncoder;
    private FontMetricsResolver $fontMetricsResolver;

    public function __construct(
        ?FontAssetCollection $fontAssets = null
    ) {
        $fontAssets ??= FontAssetCollection::empty();
        $this->textEncoder = new TextEncoder($fontAssets);
        $this->fontMetricsResolver = new FontMetricsResolver($fontAssets);
    }

    /**
     * @throws UnsupportedTextException
     */
    public function measure(TextRun $textRun, float $fontSize, float $characterSpacing = 0.0): float
    {
        return $this->measureSegments($this->textEncoder->encodeBytes($textRun), $fontSize, $characterSpacing);
    }

    /**
     * Where byte offsets of a text lie within its width when the text is shaped in one piece, as a layout
     * engine shapes a paragraph: a line broken out of the text between two of the offsets is as wide as the
     * width between them.
     *
     * @param list<int> $offsets byte offsets into the text, each behind a character, in rising order
     *
     * @throws UnsupportedTextException
     */
    public function positions(TextRun $textRun, float $fontSize, array $offsets, float $characterSpacing = 0.0): TextPositions
    {
        // What the code units add to the width of the text up to an offset. A code unit belongs to the text up to the end of its character.
        $added = [];

        foreach ($this->textEncoder->encodeBytes($textRun) as $segment) {
            $codeUnits = $segment->codeUnits();
            $textEnds = $segment->textEnds();

            if (count($textEnds) !== count($codeUnits)) {
                throw new LogicException('A segment must state the offset of the text each of its code units belongs to.');
            }

            $metrics = $this->fontMetricsResolver->resolve($segment->font());
            $kerning = $segment->kerning();

            foreach ($codeUnits as $index => $codeUnit) {
                $end = $textEnds[$index];
                [$width, $units] = $added[$end] ?? [0.0, 0];
                $added[$end] = [$width + $metrics->widthForCode($codeUnit) + ($kerning[$index] ?? 0), $units + 1];
            }
        }

        ksort($added);
        $boundaries = array_keys($added);
        $widths = [];
        $codeUnitsByOffset = [];
        $width = 0.0;
        $units = 0;
        $behind = 0;

        foreach ($offsets as $offset) {
            while ($behind < count($boundaries) && $boundaries[$behind] <= $offset) {
                [$addition, $count] = $added[$boundaries[$behind]];
                $width += $addition;
                $units += $count;
                ++$behind;
            }

            $widths[$offset] = $width;
            $codeUnitsByOffset[$offset] = $units;
        }

        return new TextPositions($fontSize, $widths, $codeUnitsByOffset, $characterSpacing);
    }

    /**
     * Character spacing is added between characters only, so the width never includes spacing after the last one.
     * A glyph that stands for several characters, such as a ligature, is one character to the spacing.
     *
     * @param list<EncodedText> $segments
     */
    public function measureSegments(array $segments, float $fontSize, float $characterSpacing = 0.0): float
    {
        $width = 0;
        $characterCount = 0;

        foreach ($segments as $segment) {
            $metrics = $this->fontMetricsResolver->resolve($segment->font());
            $kerning = $segment->kerning();

            foreach ($segment->codeUnits() as $index => $codeUnit) {
                $width += $metrics->widthForCode($codeUnit) + ($kerning[$index] ?? 0);
                ++$characterCount;
            }
        }

        $widthInPoints = ($width / 1000) * $fontSize;

        if ($characterCount > 1 && $characterSpacing !== 0.0) {
            $widthInPoints += $characterSpacing * ($characterCount - 1);
        }

        return round($widthInPoints, 4);
    }

    public function fontMetrics(FontReference $font): FontMetrics
    {
        return $this->fontMetricsResolver->resolve($font);
    }
}
