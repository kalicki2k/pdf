<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Navigation;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\Text\TextRun;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayout;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayouter;
use Kalle\Pdf\Internal\TextLayout\TextBlockLine;
use Kalle\Pdf\TableOfContentsOptions;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextOptions;

final readonly class TableOfContentsLayouter
{
    public const float TITLE_SPACING = 12.0;
    public const float PAGE_NUMBER_GAP = 12.0;
    private const float LEADER_EDGE_GAP = 4.0;
    private const string LEADER_GLYPH = '.';
    private const int MIN_LEADER_REPEAT_COUNT = 2;

    public function __construct(
        private TextBlockLayouter $textBlockLayouter,
        private TextMeasurer $textMeasurer
    ) {}

    /**
     * @param list<TableOfContentsEntry> $entries
     *
     * @throws ValidationException
     */
    public function pageNumberColumnWidth(array $entries, TableOfContentsOptions $options): float
    {
        if (!$options->showPageNumbers()) {
            return 0.0;
        }

        $maxWidth = 0.0;

        foreach ($entries as $entry) {
            $pageNumberLabel = $entry->pageNumberLabel();

            if ($pageNumberLabel === null) {
                continue;
            }

            $maxWidth = max($maxWidth, $this->textMeasurer->measure(
                new TextRun($pageNumberLabel, $this->fontReference($options->textOptions())),
                $options->entryFontSize(),
                $this->characterSpacing($options)
            ));
        }

        return round($maxWidth, 4);
    }

    /**
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function layoutTitle(?string $title, float $width, TableOfContentsOptions $options): ?TextBlockLayout
    {
        if ($title === null) {
            return null;
        }

        return $this->textBlockLayouter->layout(
            $title,
            $width,
            $this->fontReference($options->textOptions()),
            $options->titleFontSize(),
            $this->titleLineHeight($options),
            TextAlignment::Left,
            $this->characterSpacing($options)
        );
    }

    /**
     * @throws ValidationException
     */
    public function layoutEntry(
        TableOfContentsEntry $entry,
        float $regionWidth,
        float $pageNumberColumnWidth,
        TableOfContentsOptions $options
    ): TableOfContentsRowLayout {
        $reservedPageNumberWidth = $pageNumberColumnWidth > 0.0
            ? round($pageNumberColumnWidth + self::PAGE_NUMBER_GAP, 4)
            : 0.0;
        $titleColumnWidth = round($regionWidth - $reservedPageNumberWidth, 4);
        $indentationWidth = round($entry->depth() * $options->indentation(), 4);
        $availableTitleWidth = round($titleColumnWidth - $indentationWidth, 4);

        if ($availableTitleWidth <= 0.0) {
            throw new ValidationException(
                'The table of contents region width is too small for the current indentation and page number settings.'
            );
        }

        $titleLayout = $this->textBlockLayouter->layout(
            $entry->title(),
            $availableTitleWidth,
            $this->fontReference($options->textOptions()),
            $options->entryFontSize(),
            $this->entryLineHeight($options),
            TextAlignment::Left,
            $this->characterSpacing($options)
        );

        $pageNumberWidth = $entry->pageNumberLabel() === null || !$options->showPageNumbers()
            ? 0.0
            : round($this->textMeasurer->measure(
                new TextRun($entry->pageNumberLabel(), $this->fontReference($options->textOptions())),
                $options->entryFontSize(),
                $this->characterSpacing($options)
            ), 4);

        [$leaderText, $leaderOffsetX] = $this->layoutLeader(
            $entry,
            $titleLayout->lines(),
            $regionWidth,
            $pageNumberWidth,
            $options
        );

        return new TableOfContentsRowLayout(
            $entry,
            $titleLayout->lines(),
            $titleLayout->height(),
            $pageNumberWidth,
            $leaderText,
            $leaderOffsetX
        );
    }

    public function titleLineHeight(TableOfContentsOptions $options): float
    {
        return round($options->titleFontSize() * 1.2, 4);
    }

    public function entryLineHeight(TableOfContentsOptions $options): float
    {
        return $options->lineHeight() ?? round($options->entryFontSize() * 1.2, 4);
    }

    private function fontReference(?TextOptions $options): FontReference
    {
        return $options?->font()?->reference() ?? FontReference::helvetica();
    }

    private function characterSpacing(TableOfContentsOptions $options): float
    {
        return $options->textOptions()?->characterSpacing() ?? 0.0;
    }

    /**
     * @param list<TextBlockLine> $titleLines
     *
     * @return array{0: ?string, 1: ?float}
     *
     * @throws ValidationException
     */
    private function layoutLeader(
        TableOfContentsEntry $entry,
        array $titleLines,
        float $regionWidth,
        float $pageNumberWidth,
        TableOfContentsOptions $options
    ): array {
        if (
            !$options->showDottedLeaders()
            || !$options->showPageNumbers()
            || $entry->pageNumberLabel() === null
            || $pageNumberWidth <= 0.0
            || $titleLines === []
        ) {
            return [null, null];
        }

        $firstLine = $titleLines[0];
        $leaderStartX = round(
            ($entry->depth() * $options->indentation()) + $firstLine->xOffset() + $firstLine->width() + self::LEADER_EDGE_GAP,
            4
        );
        $pageNumberStartX = round($regionWidth - $pageNumberWidth, 4);
        $leaderEndX = round($pageNumberStartX - self::LEADER_EDGE_GAP, 4);
        $availableWidth = round($leaderEndX - $leaderStartX, 4);

        if ($availableWidth <= 0.0) {
            return [null, null];
        }

        $fontReference = $this->fontReference($options->textOptions());
        $characterSpacing = $this->characterSpacing($options);
        $leaderGlyphWidth = round($this->textMeasurer->measure(
            new TextRun(self::LEADER_GLYPH, $fontReference),
            $options->entryFontSize(),
            $characterSpacing
        ), 4);

        if ($leaderGlyphWidth <= 0.0) {
            return [null, null];
        }

        $repeatCount = (int) floor(($availableWidth + 0.0001) / ($leaderGlyphWidth + $characterSpacing));

        if ($repeatCount < self::MIN_LEADER_REPEAT_COUNT) {
            return [null, null];
        }

        $leaderText = str_repeat(self::LEADER_GLYPH, $repeatCount);

        while ($leaderText !== '' && $this->textMeasurer->measure(
            new TextRun($leaderText, $fontReference),
            $options->entryFontSize(),
            $characterSpacing
        ) > ($availableWidth + 0.0001)) {
            $leaderText = substr($leaderText, 0, -1);
        }

        if (strlen($leaderText) < self::MIN_LEADER_REPEAT_COUNT) {
            return [null, null];
        }

        return [$leaderText, $leaderStartX];
    }
}
