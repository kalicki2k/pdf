<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\InvalidImageException;
use Kalle\Pdf\Exception\UnsupportedImageException;
use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Internal\Content\DrawImageOperation;
use Kalle\Pdf\Internal\Content\DrawLineOperation;
use Kalle\Pdf\Internal\Content\DrawRectOperation;
use Kalle\Pdf\Internal\Content\DrawTextOperation;
use Kalle\Pdf\Internal\Content\PageOperation;
use Kalle\Pdf\Internal\Document\PageMembership;
use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Image\ImageAssetStore;
use Kalle\Pdf\Internal\TableLayout\TableCellLayout;
use Kalle\Pdf\Internal\TableLayout\TableLayout as InternalTableLayout;
use Kalle\Pdf\Internal\TableLayout\TableLayouter;
use Kalle\Pdf\Internal\TableLayout\TablePaginator;
use Kalle\Pdf\Internal\TableLayout\TableRowLayout;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\Text\TextRun;
use Kalle\Pdf\Internal\TextLayout\TextBlockFragment;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayout;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayouter;
use Kalle\Pdf\Internal\TextLayout\TextBlockLine;
use Kalle\Pdf\Internal\TextLayout\TextBlockPaginator;
use LogicException;

/**
 * A single PDF page.
 *
 * Coordinates use raw PDF user space in points with the origin in the bottom-left corner.
 * Negative coordinates and drawing outside the visible page area remain valid operations.
 */
final class Page
{
    /** @var list<PageOperation> */
    private array $operations = [];
    /** @var list<array{rect:LinkRect,target:LinkTarget}> */
    private array $links = [];
    private ImageAssetStore $imageAssets;
    private FontAssetStore $fontAssets;
    private ?string $documentContextId = null;
    private ?PageMembership $pageMembership = null;
    private bool $detached = false;

    public function __construct(private readonly PageSize $size)
    {
        $this->imageAssets = new ImageAssetStore();
        $this->fontAssets = new FontAssetStore();
    }

    public function size(): PageSize
    {
        return $this->size;
    }

    /**
     * Draw text with the built-in Helvetica base font.
     *
     * The text position and font size are expressed in PDF points. Embedded TrueType fonts, RGB text color,
     * character spacing, underline and strikethrough can be selected through {@see TextOptions}. Characters
     * that the selected font does not cover are taken from the fallback fonts of the options and then from
     * those registered on the document. The language of the text and the OpenType features it asks for shape
     * it as they do when measuring.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function drawText(
        string $text,
        float $x,
        float $y,
        float $fontSize = 12.0,
        ?TextOptions $options = null
    ): self {
        self::assertFiniteCoordinate($x, 'x');
        self::assertFiniteCoordinate($y, 'y');
        self::assertPositiveFinite($fontSize, 'Font size');
        $font = $options?->font();

        if ($font !== null && $this->documentContextId !== null && $font->documentContextId() !== $this->documentContextId) {
            throw new ValidationException('The provided font was registered on a different document.');
        }

        $this->operations[] = new DrawTextOperation(
            new TextRun($text, $font?->reference() ?? FontReference::helvetica(), $options?->language() ?? '', $options?->features() ?? [], $this->fallbackFontReferences($options)),
            $x,
            $y,
            $fontSize,
            $options?->color(),
            $options?->underline() ?? false,
            $options?->strikethrough() ?? false,
            $options?->characterSpacing() ?? 0.0
        );

        return $this;
    }

    /**
     * Draw a wrapped text block inside a fixed width.
     *
     * Spaces and tabs act as wrap opportunities and collapse to single spaces between tokens.
     * Explicit newlines are preserved. Overlong tokens are split deterministically at character
     * boundaries; if a single character exceeds the block width, it is placed alone on a line.
     * The provided width always refers to the text content area. Optional padding expands the
     * outer visual box around that content area.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function drawTextBlock(
        string $text,
        float $x,
        float $y,
        float $width,
        ?TextBlockOptions $options = null
    ): TextBlockResult {
        self::assertFiniteCoordinate($x, 'x');
        self::assertFiniteCoordinate($y, 'y');
        self::assertPositiveFinite($width, 'Text block width');

        $resolved = $this->resolveTextBlockOptions($options);
        $layout = $this->layoutTextBlock($text, $width, $resolved);

        return $this->renderTextBlockLayout($layout->lines(), $x, $y, $width, $resolved);
    }

    /**
     * Draw a simple eager table using the current text and rectangle foundations.
     *
     * The `x` and `y` coordinates describe the top-left outer corner of the table. Column widths
     * are resolved deterministically from the table width and the configured flex columns.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function drawTable(
        Table $table,
        float $x,
        float $y,
        float $width,
        ?TableOptions $options = null
    ): TableResult {
        self::assertFiniteCoordinate($x, 'x');
        self::assertFiniteCoordinate($y, 'y');
        self::assertPositiveFinite($width, 'Table width');

        if ($table->header() === null && $table->rows() === []) {
            throw new ValidationException('Tables must contain at least a header row or one body row.');
        }

        $resolvedOptions = $this->resolveTableOptions($options);
        $layout = $this->layoutTable($table, $width, $resolvedOptions);

        return $this->renderTableLayout($layout, $x, $y);
    }

    /**
     * Draw the leading fragment of a table inside a bounded outer height.
     *
     * The provided width continues to refer to the full table width. Whole body rows remain
     * atomic in this milestone. If the table defines a header row, continuation fragments repeat
     * that header automatically. A body row that cannot fit into an otherwise empty fragment
     * region fails explicitly instead of being split.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function drawTableFragment(
        Table $table,
        float $x,
        float $y,
        float $width,
        float $maxHeight,
        ?TableOptions $options = null
    ): TableFragmentResult {
        self::assertFiniteCoordinate($x, 'x');
        self::assertFiniteCoordinate($y, 'y');
        self::assertPositiveFinite($width, 'Table width');
        self::assertPositiveFinite($maxHeight, 'Table fragment max height');

        if ($table->header() === null && $table->rows() === []) {
            throw new ValidationException('Tables must contain at least a header row or one body row.');
        }

        $resolvedOptions = $this->resolveTableOptions($options);
        $layout = $this->layoutTable($table, $width, $resolvedOptions);

        return $this->renderTableFragmentFromLayout($layout, $x, $y, $maxHeight);
    }

    /**
     * Continue a previously fragmented table on another page manually.
     *
     * The continuation preserves resolved column widths, repeated-header behavior and cell
     * styling from the original fragment.
     *
     * @throws ValidationException
     */
    public function continueTableFragment(
        TableContinuation $continuation,
        float $x,
        float $y,
        float $maxHeight
    ): TableFragmentResult {
        self::assertFiniteCoordinate($x, 'x');
        self::assertFiniteCoordinate($y, 'y');
        self::assertPositiveFinite($maxHeight, 'Table fragment max height');

        return $this->renderTableFragmentFromLayout($continuation->layout(), $x, $y, $maxHeight);
    }

    /**
     * Draw the leading fragment of a wrapped text block inside a bounded outer height.
     *
     * The provided width continues to refer to the text content area. The maximum height refers
     * to the fragment's outer box height, including padding when configured. If no line fits,
     * the method renders nothing and returns a continuation for the full remaining content.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function drawTextBlockFragment(
        string $text,
        float $x,
        float $y,
        float $width,
        float $maxHeight,
        ?TextBlockOptions $options = null
    ): TextBlockFragmentResult {
        self::assertFiniteCoordinate($x, 'x');
        self::assertFiniteCoordinate($y, 'y');
        self::assertPositiveFinite($width, 'Text block width');
        self::assertPositiveFinite($maxHeight, 'Text block fragment max height');

        $resolved = $this->resolveTextBlockOptions($options);
        $layout = $this->layoutTextBlock($text, $width, $resolved);

        return $this->renderTextBlockFragmentFromLayout($layout, $x, $y, $width, $maxHeight, $resolved);
    }

    /**
     * Continue a previously fragmented text block on another page manually.
     *
     * @throws ValidationException
     */
    public function continueTextBlockFragment(
        TextBlockContinuation $continuation,
        float $x,
        float $y,
        float $maxHeight
    ): TextBlockFragmentResult {
        self::assertFiniteCoordinate($x, 'x');
        self::assertFiniteCoordinate($y, 'y');
        self::assertPositiveFinite($maxHeight, 'Text block fragment max height');

        $resolved = $this->resolveTextBlockOptions($continuation->options());

        return $this->renderTextBlockFragment(
            $continuation->remainingLines(),
            $x,
            $y,
            $continuation->contentWidth(),
            $maxHeight,
            $resolved
        );
    }

    /**
     * Draw a stroked line.
     *
     * Coordinates and stroke width are expressed in PDF points. Stroke color defaults to black.
     *
     * @throws ValidationException
     */
    public function drawLine(
        float $x1,
        float $y1,
        float $x2,
        float $y2,
        float $strokeWidth = 1.0,
        ?LineStyle $style = null
    ): self {
        self::assertFiniteCoordinate($x1, 'x1');
        self::assertFiniteCoordinate($y1, 'y1');
        self::assertFiniteCoordinate($x2, 'x2');
        self::assertFiniteCoordinate($y2, 'y2');
        self::assertPositiveFinite($strokeWidth, 'Stroke width');

        $this->operations[] = new DrawLineOperation(
            $x1,
            $y1,
            $x2,
            $y2,
            $strokeWidth,
            $style ?? new LineStyle()
        );

        return $this;
    }

    /**
     * Draw a stroked rectangle.
     *
     * Position, dimensions and stroke width are expressed in PDF points. Rectangles are
     * stroked in black by default. RGB fill and stroke colors can be provided through
     * {@see RectangleStyle}.
     *
     * @throws ValidationException
     */
    public function drawRect(
        float $x,
        float $y,
        float $width,
        float $height,
        float $strokeWidth = 1.0,
        ?RectangleStyle $style = null
    ): self {
        self::assertFiniteCoordinate($x, 'x');
        self::assertFiniteCoordinate($y, 'y');
        self::assertPositiveFinite($width, 'Rectangle width');
        self::assertPositiveFinite($height, 'Rectangle height');
        self::assertPositiveFinite($strokeWidth, 'Stroke width');

        $this->operations[] = new DrawRectOperation(
            $x,
            $y,
            $width,
            $height,
            $strokeWidth,
            $style ?? RectangleStyle::stroke()
        );

        return $this;
    }

    /**
     * Draw an image at a fixed position and size.
     *
     * Position and dimensions are expressed in PDF points. The current alpha supports JPEG,
     * 8-bit grayscale PNG and 8-bit RGB PNG without transparency or interlacing.
     *
     * @throws ValidationException
     * @throws InvalidImageException
     * @throws UnsupportedImageException
     */
    public function drawImage(string $path, float $x, float $y, float $width, float $height): self
    {
        self::assertFiniteCoordinate($x, 'x');
        self::assertFiniteCoordinate($y, 'y');
        self::assertPositiveFinite($width, 'Image width');
        self::assertPositiveFinite($height, 'Image height');

        $this->operations[] = new DrawImageOperation(
            $this->imageAssets->resolvePath($path),
            $x,
            $y,
            $width,
            $height
        );

        return $this;
    }

    /**
     * Add a clickable link region to the page.
     *
     * Link regions are independent from text or image rendering so the same rectangle model can
     * be reused over arbitrary page content. Internal page and anchor targets must belong to the
     * same document context as this page.
     *
     * @throws ValidationException
     */
    public function addLink(LinkRect $rect, LinkTarget $target): self
    {
        $this->assertCanMutateNavigation('Links can only be added to a page that currently belongs to this document.');
        $anchorTarget = $target->anchorTarget();

        if (
            $anchorTarget !== null
            && $this->documentContextId !== null
            && $anchorTarget->documentContextId() !== $this->documentContextId
        ) {
            throw new ValidationException('The provided link target anchor belongs to a different document.');
        }

        if (
            $anchorTarget !== null
            && $this->pageMembership !== null
            && !$this->pageMembership->contains($anchorTarget->page())
        ) {
            throw new ValidationException('The provided link target anchor does not belong to this document.');
        }

        if (
            $target->isPage()
            && $this->documentContextId !== null
            && $target->pageTarget()?->documentContextId() !== $this->documentContextId
        ) {
            throw new ValidationException('The provided link target page belongs to a different document.');
        }

        if (
            $target->isPage()
            && $this->pageMembership !== null
            && ($targetPage = $target->pageTarget()) !== null
            && !$this->pageMembership->contains($targetPage)
        ) {
            throw new ValidationException('The provided link target page does not belong to this document.');
        }

        $this->links[] = ['rect' => $rect, 'target' => $target];

        return $this;
    }

    /**
     * Create a reusable anchor handle bound to this page and a vertical destination position.
     *
     * Anchors are eager library-level handles resolved into direct PDF destinations during
     * document snapshot building. The y coordinate uses raw PDF points and may be outside the
     * visible page box as long as it is finite.
     *
     * @throws ValidationException
     */
    public function addAnchor(float $y): Anchor
    {
        $this->assertCanMutateNavigation('Anchors can only be created on a page that currently belongs to this document.');

        return Anchor::on($this, $y);
    }

    /**
     * @internal
     *
     * @return list<PageOperation>
     */
    public function operations(): array
    {
        return $this->operations;
    }

    /**
     * @internal
     *
     * @return list<array{rect:LinkRect,target:LinkTarget}>
     */
    public function links(): array
    {
        return $this->links;
    }

    /**
     * @internal
     */
    public function bindImageAssetStore(ImageAssetStore $imageAssets): void
    {
        $this->imageAssets = $imageAssets;
    }

    /**
     * @internal
     */
    public function bindFontAssetStore(FontAssetStore $fontAssets): void
    {
        $this->fontAssets = $fontAssets;
    }

    /**
     * @internal
     */
    public function bindDocumentContextId(string $documentContextId): void
    {
        $this->documentContextId = $documentContextId;
    }

    /**
     * @internal
     */
    public function bindPageMembership(PageMembership $pageMembership): void
    {
        $this->pageMembership = $pageMembership;
    }

    /**
     * @internal
     */
    public function documentContextId(): ?string
    {
        return $this->documentContextId;
    }

    /**
     * @internal
     */
    public function markDetached(): void
    {
        $this->detached = true;
    }

    /**
     * @internal
     */
    public function copyRenderableStateFrom(Page $source): void
    {
        $this->replaceRenderableState($source->operations, $source->links);
    }

    /**
     * @internal
     *
     * @param list<PageOperation> $operations
     * @param list<array{rect:LinkRect,target:LinkTarget}> $links
     */
    public function replaceRenderableState(array $operations, array $links): void
    {
        $this->operations = $operations;
        $this->links = $links;
    }

    /**
     * The fallback fonts of text options as references. They must belong to the document of the page, as the
     * font of the text must.
     *
     * @return list<FontReference>
     *
     * @throws ValidationException
     */
    private function fallbackFontReferences(?TextOptions $options): array
    {
        $references = [];

        foreach ($options?->fallbackFonts() ?? [] as $fallbackFont) {
            if ($this->documentContextId !== null && $fallbackFont->documentContextId() !== $this->documentContextId) {
                throw new ValidationException('The provided font was registered on a different document.');
            }

            $references[] = $fallbackFont->reference();
        }

        return $references;
    }

    private function assertCompatibleFont(?Font $font): void
    {
        if ($font === null) {
            return;
        }

        if ($this->documentContextId !== null && $font->documentContextId() !== $this->documentContextId) {
            throw new ValidationException('The provided font was registered on a different document.');
        }

        if ($font->reference()->isEmbedded()) {
            try {
                $this->fontAssets->fontFor($font->reference()->embeddedFont());
            } catch (LogicException) {
                throw new ValidationException('The provided font is not available in this page context.');
            }
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertCanMutateNavigation(string $message): void
    {
        if ($this->detached) {
            throw new ValidationException($message);
        }
    }

    private static function textOptionsFor(TextBlockOptions $options): TextOptions
    {
        $textOptions = TextOptions::defaults();

        if ($options->font() !== null) {
            $textOptions = $textOptions->andFont($options->font());
        }

        if ($options->color() !== null) {
            $textOptions = $textOptions->andColor($options->color());
        }

        if ($options->characterSpacing() !== 0.0) {
            $textOptions = $textOptions->andCharacterSpacing($options->characterSpacing());
        }

        if ($options->underline()) {
            $textOptions = $textOptions->andUnderline();
        }

        if ($options->strikethrough()) {
            $textOptions = $textOptions->andStrikethrough();
        }

        return $textOptions;
    }

    private function resolveTextBlockOptions(?TextBlockOptions $options): TextBlockOptions
    {
        $options ??= new TextBlockOptions();
        self::assertPositiveFinite($options->fontSize(), 'Font size');

        $lineHeight = $options->lineHeight() ?? round($options->fontSize() * 1.2, 4);
        self::assertPositiveFinite($lineHeight, 'Line height');

        $font = $options->font();
        $this->assertCompatibleFont($font);

        return new TextBlockOptions(
            font: $font,
            fontSize: $options->fontSize(),
            lineHeight: $lineHeight,
            alignment: $options->alignment(),
            color: $options->color(),
            padding: $options->padding() ?? Padding::zero(),
            boxStyle: $options->boxStyle(),
            characterSpacing: $options->characterSpacing(),
            underline: $options->underline(),
            strikethrough: $options->strikethrough()
        );
    }

    private function resolveTableOptions(?TableOptions $options): TableOptions
    {
        $options ??= TableOptions::default();

        return TableOptions::default()
            ->withHeaderCellOptions($this->resolveTextBlockOptions($options->headerCellOptions()))
            ->withBodyCellOptions($this->resolveTextBlockOptions($options->bodyCellOptions()));
    }

    private function layoutTextBlock(string $text, float $width, TextBlockOptions $options): TextBlockLayout
    {
        $font = $options->font();

        return (new TextBlockLayouter(new TextMeasurer($this->fontAssets->snapshot())))->layout(
            $text,
            $width,
            $font?->reference() ?? FontReference::helvetica(),
            $options->fontSize(),
            $options->lineHeight() ?? round($options->fontSize() * 1.2, 4),
            $options->alignment(),
            $options->characterSpacing()
        );
    }

    private function layoutTable(Table $table, float $width, TableOptions $options): InternalTableLayout
    {
        return (new TableLayouter(new TextBlockLayouter(new TextMeasurer($this->fontAssets->snapshot()))))->layout(
            $table,
            $width,
            $options->headerCellOptions(),
            $options->bodyCellOptions()
        );
    }

    private function renderTableLayout(InternalTableLayout $layout, float $x, float $y): TableResult
    {
        $this->assertTableLayoutCompatibleFonts($layout);

        $currentY = $y;
        $rowCount = 0;
        $headerRendered = false;

        if ($layout->headerRow() !== null) {
            $this->renderTableRow($layout->headerRow(), $x, $currentY);
            $currentY = round($currentY - $layout->headerRow()->height(), 4);
            $headerRendered = true;
        }

        foreach ($layout->bodyRows() as $row) {
            $this->renderTableRow($row, $x, $currentY);
            $currentY = round($currentY - $row->height(), 4);
            ++$rowCount;
        }

        return new TableResult($rowCount, $headerRendered, $layout->totalHeight(), $currentY);
    }

    private function renderTableFragmentFromLayout(
        InternalTableLayout $layout,
        float $x,
        float $y,
        float $maxHeight
    ): TableFragmentResult {
        $fragment = (new TablePaginator())->paginate($layout, $maxHeight);
        $tableResult = $this->renderTableLayout($fragment->renderedLayout(), $x, $y);

        return new TableFragmentResult(
            $tableResult->rowCount(),
            $tableResult->headerRendered(),
            $tableResult->height(),
            $tableResult->finalY(),
            $fragment->hasOverflow() ? new TableContinuation($fragment->continuationLayout()) : null
        );
    }

    private function renderTableRow(TableRowLayout $row, float $x, float $rowTop): void
    {
        $cellX = $x;

        foreach ($row->cells() as $cell) {
            $this->renderTableCell($cell, $cellX, $rowTop, $row->height());
            $cellX = round($cellX + $cell->outerWidth(), 4);
        }
    }

    private function renderTableCell(TableCellLayout $cell, float $x, float $rowTop, float $rowHeight): void
    {
        $options = $cell->options();
        $padding = $options->padding() ?? Padding::zero();

        if ($options->boxStyle() !== null) {
            $this->drawRect(
                $x,
                round($rowTop - $rowHeight, 4),
                $cell->outerWidth(),
                $rowHeight,
                1.0,
                $options->boxStyle()
            );
        }

        $textOptions = self::textOptionsFor($options);
        $baselineY = round($rowTop - $options->fontSize() - $padding->top(), 4);

        foreach ($cell->textLayout()->lines() as $index => $line) {
            if ($line->text() === '') {
                continue;
            }

            $this->drawText(
                $line->text(),
                round($x + $padding->left() + $line->xOffset(), 4),
                round($baselineY - ($index * $cell->textLayout()->lineHeight()), 4),
                $options->fontSize(),
                $textOptions
            );
        }
    }

    private function assertTableLayoutCompatibleFonts(InternalTableLayout $layout): void
    {
        $this->assertTableRowCompatibleFonts($layout->headerRow());

        foreach ($layout->bodyRows() as $row) {
            $this->assertTableRowCompatibleFonts($row);
        }
    }

    private function assertTableRowCompatibleFonts(?TableRowLayout $row): void
    {
        if ($row === null) {
            return;
        }

        foreach ($row->cells() as $cell) {
            $this->assertCompatibleFont($cell->options()->font());
        }
    }

    /**
     * @param list<TextBlockLine> $lines
     */
    private function renderTextBlockLayout(
        array $lines,
        float $x,
        float $y,
        float $width,
        TextBlockOptions $options
    ): TextBlockResult {
        $metrics = $this->renderResolvedTextBlockLines($lines, $x, $y, $width, $options);

        return new TextBlockResult(
            $metrics['lineCount'],
            $metrics['contentHeight'],
            $metrics['finalBaselineY'],
            $metrics['outerWidth'],
            $metrics['outerHeight']
        );
    }

    private function renderTextBlockFragmentFromLayout(
        TextBlockLayout $layout,
        float $x,
        float $y,
        float $width,
        float $maxHeight,
        TextBlockOptions $options
    ): TextBlockFragmentResult {
        $padding = $options->padding() ?? Padding::zero();
        $maxContentHeight = round($maxHeight - $padding->vertical(), 4);
        $fragment = (new TextBlockPaginator())->paginate($layout, $maxContentHeight);

        return $this->renderTextBlockFragment($fragment->renderedLines(), $x, $y, $width, $maxHeight, $options, $fragment);
    }

    /**
     * @param list<TextBlockLine> $lines
     */
    private function renderTextBlockFragment(
        array $lines,
        float $x,
        float $y,
        float $width,
        float $maxHeight,
        TextBlockOptions $options,
        ?TextBlockFragment $precomputedFragment = null
    ): TextBlockFragmentResult {
        $padding = $options->padding() ?? Padding::zero();
        $outerWidth = round($width + $padding->horizontal(), 4);

        $fragment = $precomputedFragment;
        if ($fragment === null) {
            $layout = new TextBlockLayout($lines, $options->lineHeight() ?? round($options->fontSize() * 1.2, 4));
            $maxContentHeight = round($maxHeight - $padding->vertical(), 4);
            $fragment = (new TextBlockPaginator())->paginate($layout, $maxContentHeight);
        }

        if ($fragment->renderedLineCount() === 0) {
            return new TextBlockFragmentResult(
                0,
                0.0,
                $outerWidth,
                0.0,
                $y,
                $fragment->hasOverflow()
                    ? new TextBlockContinuation($fragment->remainingLines(), $width, $options)
                    : null
            );
        }

        $metrics = $this->renderResolvedTextBlockLines($fragment->renderedLines(), $x, $y, $width, $options);

        return new TextBlockFragmentResult(
            $metrics['lineCount'],
            $metrics['contentHeight'],
            $metrics['outerWidth'],
            $metrics['outerHeight'],
            $metrics['finalBaselineY'],
            $fragment->hasOverflow()
                ? new TextBlockContinuation($fragment->remainingLines(), $width, $options)
                : null
        );
    }

    /**
     * @param list<TextBlockLine> $lines
     *
     * @return array{lineCount:int, contentHeight:float, outerWidth:float, outerHeight:float, finalBaselineY:float}
     */
    private function renderResolvedTextBlockLines(
        array $lines,
        float $x,
        float $y,
        float $width,
        TextBlockOptions $options
    ): array {
        $padding = $options->padding() ?? Padding::zero();
        $lineHeight = $options->lineHeight() ?? round($options->fontSize() * 1.2, 4);
        $contentHeight = round(count($lines) * $lineHeight, 4);
        $outerWidth = round($width + $padding->horizontal(), 4);
        $outerHeight = count($lines) === 0 ? 0.0 : round($contentHeight + $padding->vertical(), 4);

        if ($options->boxStyle() !== null && count($lines) > 0) {
            $this->drawRect(
                round($x - $padding->left(), 4),
                round(($y + $options->fontSize() + $padding->top()) - $outerHeight, 4),
                $outerWidth,
                $outerHeight,
                1.0,
                $options->boxStyle()
            );
        }

        $textOptions = self::textOptionsFor($options);

        foreach ($lines as $index => $line) {
            if ($line->text() === '') {
                continue;
            }

            $this->drawText(
                $line->text(),
                round($x + $line->xOffset(), 4),
                round($y - ($index * $lineHeight), 4),
                $options->fontSize(),
                $textOptions
            );
        }

        return [
            'lineCount' => count($lines),
            'contentHeight' => $contentHeight,
            'outerWidth' => $outerWidth,
            'outerHeight' => $outerHeight,
            'finalBaselineY' => count($lines) === 0 ? $y : round($y - ((count($lines) - 1) * $lineHeight), 4),
        ];
    }

    private static function assertFiniteCoordinate(float $value, string $name): void
    {
        if (!is_finite($value)) {
            throw new ValidationException(sprintf('%s coordinate must be a finite number in PDF points.', $name));
        }
    }

    private static function assertPositiveFinite(float $value, string $name): void
    {
        if (!is_finite($value) || $value <= 0.0) {
            throw new ValidationException(sprintf('%s must be a positive finite number in PDF points.', $name));
        }
    }
}
