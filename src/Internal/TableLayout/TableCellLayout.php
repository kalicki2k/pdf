<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TableLayout;

use Kalle\Pdf\Internal\TextLayout\TextBlockLayout;
use Kalle\Pdf\TextBlockOptions;

final readonly class TableCellLayout
{
    public function __construct(
        private string $text,
        private TextBlockOptions $options,
        private float $outerWidth,
        private float $contentWidth,
        private TextBlockLayout $textLayout,
        private float $outerHeight
    ) {}

    public function text(): string
    {
        return $this->text;
    }

    public function options(): TextBlockOptions
    {
        return $this->options;
    }

    public function outerWidth(): float
    {
        return $this->outerWidth;
    }

    public function contentWidth(): float
    {
        return $this->contentWidth;
    }

    public function textLayout(): TextBlockLayout
    {
        return $this->textLayout;
    }

    public function outerHeight(): float
    {
        return $this->outerHeight;
    }
}
