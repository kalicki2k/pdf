<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Internal\Content\DrawImageOperation;
use Kalle\Pdf\Internal\Content\DrawImportedPdfPageOperation;
use Kalle\Pdf\Internal\Content\DrawLineOperation;
use Kalle\Pdf\Internal\Content\DrawRectOperation;
use Kalle\Pdf\Internal\Content\DrawTextOperation;
use Kalle\Pdf\Internal\Content\PageOperation;
use Kalle\Pdf\Internal\Document\PageDefinition;
use Kalle\Pdf\Internal\Text\EncodedText;
use Kalle\Pdf\Internal\Text\TextEncoder;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use LogicException;

final class PageContentRenderer
{
    public function __construct(
        private readonly TextEncoder $textEncoder = new TextEncoder(),
        private readonly ?TextMeasurer $textMeasurer = null
    ) {}

    /**
     * @throws UnsupportedTextException
     */
    public function render(PageDefinition $page, ResourceRegistry $resources): string
    {
        $builder = new ContentStreamBuilder();

        foreach ($page->operations() as $operation) {
            $this->renderOperation($operation, $builder, $resources);
        }

        return $builder->build();
    }

    /**
     * @throws UnsupportedTextException
     */
    private function renderOperation(
        PageOperation $operation,
        ContentStreamBuilder $builder,
        ResourceRegistry $resources
    ): void {
        if ($operation instanceof DrawTextOperation) {
            $this->renderText($operation, $builder, $resources);

            return;
        }

        if ($operation instanceof DrawLineOperation) {
            $this->renderLine($operation, $builder);

            return;
        }

        if ($operation instanceof DrawRectOperation) {
            $this->renderRectangle($operation, $builder);

            return;
        }

        if ($operation instanceof DrawImageOperation) {
            $builder->saveGraphicsState();
            $builder->concatenateMatrix(
                $operation->width(),
                0.0,
                0.0,
                $operation->height(),
                $operation->x(),
                $operation->y()
            );
            $builder->drawExternalObject($resources->imageResourceName($operation->image()));
            $builder->restoreGraphicsState();

            return;
        }

        if ($operation instanceof DrawImportedPdfPageOperation) {
            $builder->saveGraphicsState();
            $builder->drawExternalObject($resources->importedPageResourceName($operation->page()));
            $builder->restoreGraphicsState();

            return;
        }

        throw new LogicException(sprintf('Unsupported page operation during content rendering: %s', $operation::class));
    }

    /**
     * Segments in other fonts continue at the current text position, so only the font changes mid-line.
     * Empty text draws nothing and needs no font resource.
     *
     * @throws UnsupportedTextException
     */
    private function renderText(
        DrawTextOperation $operation,
        ContentStreamBuilder $builder,
        ResourceRegistry $resources
    ): void {
        $segments = $this->textEncoder->encodeBytes($operation->textRun());

        if ($segments === []) {
            return;
        }

        $hasCharacterSpacing = $operation->characterSpacing() !== 0.0;
        $savesGraphicsState = $operation->color() !== null || $hasCharacterSpacing;

        if ($savesGraphicsState) {
            $builder->saveGraphicsState();
        }

        if ($operation->color() !== null) {
            $builder->setNonStrokingColor($operation->color());
        }

        if ($hasCharacterSpacing) {
            $builder->setCharacterSpacing($operation->characterSpacing());
        }

        $builder->beginText();
        $builder->setFont($resources->fontResourceName($segments[0]->font()), $operation->fontSize());
        $builder->moveTextPosition($operation->x(), $operation->y());
        $currentFontKey = $segments[0]->font()->key();

        foreach ($segments as $segment) {
            if ($segment->font()->key() !== $currentFontKey) {
                $builder->setFont($resources->fontResourceName($segment->font()), $operation->fontSize());
                $currentFontKey = $segment->font()->key();
            }

            $builder->showEncodedText($segment);
        }

        $builder->endText();
        $this->renderTextDecoration($operation, $segments, $builder);

        if ($savesGraphicsState) {
            $builder->restoreGraphicsState();
        }
    }

    /**
     * Decorations are filled rules that span the whole run, positioned from the metrics of the selected font.
     *
     * @param list<EncodedText> $segments
     */
    private function renderTextDecoration(
        DrawTextOperation $operation,
        array $segments,
        ContentStreamBuilder $builder
    ): void {
        if (!$operation->underline() && !$operation->strikethrough()) {
            return;
        }

        $textMeasurer = $this->textMeasurer ?? new TextMeasurer();
        $metrics = $textMeasurer->fontMetrics($operation->textRun()->font());
        $scale = $operation->fontSize() / 1000;
        $width = $textMeasurer->measureSegments($segments, $operation->fontSize(), $operation->characterSpacing());

        if ($operation->underline()) {
            $builder->appendRectangle(
                $operation->x(),
                $operation->y() + ($metrics->underlinePosition() * $scale),
                $width,
                $metrics->underlineThickness() * $scale
            );
            $builder->fill();
        }

        if ($operation->strikethrough()) {
            $thickness = $metrics->strikeoutThickness() * $scale;

            $builder->appendRectangle(
                $operation->x(),
                $operation->y() + ($metrics->strikeoutPosition() * $scale) - ($thickness / 2),
                $width,
                $thickness
            );
            $builder->fill();
        }
    }

    private function renderLine(
        DrawLineOperation $operation,
        ContentStreamBuilder $builder
    ): void {
        $builder->saveGraphicsState();
        $builder->setLineWidth($operation->strokeWidth());

        if ($operation->style()->strokeColor() !== null) {
            $builder->setStrokingColor($operation->style()->strokeColor());
        }

        $builder->moveTo($operation->x1(), $operation->y1());
        $builder->lineTo($operation->x2(), $operation->y2());
        $builder->stroke();
        $builder->restoreGraphicsState();
    }

    private function renderRectangle(
        DrawRectOperation $operation,
        ContentStreamBuilder $builder
    ): void {
        $style = $operation->style();

        $builder->saveGraphicsState();

        if ($style->paintsStroke()) {
            $builder->setLineWidth($operation->strokeWidth());

            if ($style->strokeColor() !== null) {
                $builder->setStrokingColor($style->strokeColor());
            }
        }

        if ($style->paintsFill() && $style->fillColor() !== null) {
            $builder->setNonStrokingColor($style->fillColor());
        }

        $builder->appendRectangle($operation->x(), $operation->y(), $operation->width(), $operation->height());

        if ($style->paintsStroke() && $style->paintsFill()) {
            $builder->fillAndStroke();
        } elseif ($style->paintsFill()) {
            $builder->fill();
        } else {
            $builder->stroke();
        }

        $builder->restoreGraphicsState();
    }
}
