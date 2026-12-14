<?php

declare(strict_types=1);

namespace Kalle\Pdf;

final readonly class TableOptions
{
    private function __construct(
        private TextBlockOptions $headerCellOptions,
        private TextBlockOptions $bodyCellOptions
    ) {}

    public static function default(): self
    {
        return new self(
            new TextBlockOptions(
                padding: Padding::uniform(6.0),
                boxStyle: RectangleStyle::strokeAndFill(Color::rgb(240, 240, 240))
            ),
            new TextBlockOptions(
                padding: Padding::uniform(6.0),
                boxStyle: RectangleStyle::stroke()
            )
        );
    }

    public function withHeaderCellOptions(TextBlockOptions $headerCellOptions): self
    {
        return new self($headerCellOptions, $this->bodyCellOptions);
    }

    public function withBodyCellOptions(TextBlockOptions $bodyCellOptions): self
    {
        return new self($this->headerCellOptions, $bodyCellOptions);
    }

    public function headerCellOptions(): TextBlockOptions
    {
        return $this->headerCellOptions;
    }

    public function bodyCellOptions(): TextBlockOptions
    {
        return $this->bodyCellOptions;
    }
}
