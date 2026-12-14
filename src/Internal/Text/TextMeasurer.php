<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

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

    public function measure(TextRun $textRun, float $fontSize): float
    {
        $encodedText = $this->textEncoder->encodeBytes($textRun);
        $metrics = $this->fontMetricsResolver->resolve($textRun->font());
        $width = 0;

        foreach ($encodedText->codeUnits() as $codeUnit) {
            $width += $metrics->widthForCode($codeUnit);
        }

        return round(($width / 1000) * $fontSize, 4);
    }
}
