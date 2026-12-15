<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Internal\Font\FontAssetCollection;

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
