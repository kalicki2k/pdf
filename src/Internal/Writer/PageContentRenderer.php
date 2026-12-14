<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Internal\Content\DrawImageOperation;
use Kalle\Pdf\Internal\Content\DrawImportedPdfPageOperation;
use Kalle\Pdf\Internal\Content\DrawLineOperation;
use Kalle\Pdf\Internal\Content\DrawRectOperation;
use Kalle\Pdf\Internal\Content\DrawTextOperation;
use Kalle\Pdf\Internal\Content\PageOperation;
use Kalle\Pdf\Internal\Document\PageDefinition;
use Kalle\Pdf\Internal\Text\TextEncoder;
use LogicException;

final class PageContentRenderer
{
    public function __construct(
        private readonly TextEncoder $textEncoder = new TextEncoder()
    ) {}

    public function render(PageDefinition $page, ResourceRegistry $resources): string
    {
        $builder = new ContentStreamBuilder();

        foreach ($page->operations() as $operation) {
            $this->renderOperation($operation, $builder, $resources);
        }

        return $builder->build();
    }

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

    private function renderText(
        DrawTextOperation $operation,
        ContentStreamBuilder $builder,
        ResourceRegistry $resources
    ): void {
        if ($operation->color() !== null) {
            $builder->saveGraphicsState();
            $builder->setNonStrokingColor($operation->color());
        }

        $encodedText = $this->textEncoder->encodeBytes($operation->textRun());
        $builder->beginText();
        $builder->setFont(
            $resources->fontResourceName($operation->textRun()->font()),
            $operation->fontSize()
        );
        $builder->moveTextPosition($operation->x(), $operation->y());
        $builder->showEncodedText($encodedText);
        $builder->endText();

        if ($operation->color() !== null) {
            $builder->restoreGraphicsState();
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
