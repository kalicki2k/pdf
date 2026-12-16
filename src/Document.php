<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\InvalidDocumentException;
use Kalle\Pdf\Exception\InvalidFontException;
use Kalle\Pdf\Exception\InvalidPdfException;
use Kalle\Pdf\Exception\UnsupportedFontException;
use Kalle\Pdf\Exception\UnsupportedPdfException;
use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Exception\WriteFailure;
use Kalle\Pdf\Internal\Content\DrawImageOperation;
use Kalle\Pdf\Internal\Content\DrawImportedPdfPageOperation;
use Kalle\Pdf\Internal\Content\DrawLineOperation;
use Kalle\Pdf\Internal\Content\DrawRectOperation;
use Kalle\Pdf\Internal\Content\DrawTextOperation;
use Kalle\Pdf\Internal\Content\PageOperation;
use Kalle\Pdf\Internal\ContentFlow\ImageBlockPlacement;
use Kalle\Pdf\Internal\ContentFlow\ImageBlockSizer;
use Kalle\Pdf\Internal\Document\DocumentDefinitionBuilder;
use Kalle\Pdf\Internal\Document\PageMembership;
use Kalle\Pdf\Internal\Font\CharacterRanges;
use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Font\VariationAxisValues;
use Kalle\Pdf\Internal\Image\ImageAssetReference;
use Kalle\Pdf\Internal\Image\ImageAssetStore;
use Kalle\Pdf\Internal\Metadata\DocumentMetadata;
use Kalle\Pdf\Internal\Navigation\TableOfContentsEntry;
use Kalle\Pdf\Internal\Navigation\TableOfContentsLayouter;
use Kalle\Pdf\Internal\Navigation\TableOfContentsPaginator;
use Kalle\Pdf\Internal\Navigation\TableOfContentsRowLayout;
use Kalle\Pdf\Internal\PdfImport\ImportedPdfPageAssetReference;
use Kalle\Pdf\Internal\PdfImport\ImportedPdfPageAssetStore;
use Kalle\Pdf\Internal\PdfImport\PdfFileImporter;
use Kalle\Pdf\Internal\Text\FontMetricsResolver;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\Text\TextRun;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayout;
use Kalle\Pdf\Internal\TextLayout\TextBlockLayouter;
use Kalle\Pdf\Internal\Writer\PdfWriter;

/**
 * Main entry point for assembling a PDF document.
 */
final class Document
{
    /** @var list<Page> */
    private array $pages = [];
    /** @var list<OutlineItem> */
    private array $outlines = [];
    private DocumentMetadata $metadata;
    private ImageAssetStore $imageAssets;
    private FontAssetStore $fontAssets;
    private ImportedPdfPageAssetStore $importedPdfAssets;
    private string $contextId;
    private ?PageTemplate $defaultPageTemplate = null;
    private PageMembership $pageMembership;

    public function __construct()
    {
        $this->metadata = DocumentMetadata::empty();
        $this->imageAssets = new ImageAssetStore();
        $this->fontAssets = new FontAssetStore();
        $this->importedPdfAssets = new ImportedPdfPageAssetStore();
        $this->contextId = (string) spl_object_id($this);
        $this->pageMembership = new PageMembership($this);
    }

    /**
     * Add a page to the document.
     */
    public function addPage(?PageSize $size = null): Page
    {
        $page = $this->createBoundPage($size ?? PageSize::A4());
        $this->pages[] = $page;

        return $page;
    }

    /**
     * Insert a new page before an existing document page.
     *
     * If no explicit size is provided, the new page reuses the reference page size.
     *
     * @throws ValidationException
     */
    public function insertPageBefore(Page $referencePage, ?PageSize $size = null): Page
    {
        $referenceIndex = $this->pageIndexOf(
            $referencePage,
            'The provided reference page does not belong to this document.'
        );
        $page = $this->createBoundPage($size ?? $referencePage->size());
        array_splice($this->pages, $referenceIndex, 0, [$page]);

        return $page;
    }

    /**
     * Insert a new page after an existing document page.
     *
     * If no explicit size is provided, the new page reuses the reference page size.
     *
     * @throws ValidationException
     */
    public function insertPageAfter(Page $referencePage, ?PageSize $size = null): Page
    {
        $referenceIndex = $this->pageIndexOf(
            $referencePage,
            'The provided reference page does not belong to this document.'
        );
        $page = $this->createBoundPage($size ?? $referencePage->size());
        array_splice($this->pages, $referenceIndex + 1, 0, [$page]);

        return $page;
    }

    /**
     * Duplicate an existing page immediately after its current position.
     *
     * The duplicate is a new document-bound page with the same page size, copied content
     * operations and copied page-local link regions. Existing document-level outlines and
     * public anchor handles are not duplicated automatically.
     *
     * @throws ValidationException
     */
    public function duplicatePageAfter(Page $sourcePage): Page
    {
        $sourceIndex = $this->pageIndexOf(
            $sourcePage,
            'The provided source page does not belong to this document.'
        );
        $duplicatePage = $this->createBoundPage($sourcePage->size(), false);
        $duplicatePage->copyRenderableStateFrom($sourcePage);
        array_splice($this->pages, $sourceIndex + 1, 0, [$duplicatePage]);

        return $duplicatePage;
    }

    /**
     * Append all current pages from another in-memory kalle/pdf document.
     *
     * Imported pages become normal target-document pages. Page-local content and link regions
     * are imported; document-level outlines from the source document are not imported in this
     * milestone.
     *
     * @throws ValidationException
     */
    public function appendDocument(Document $source): DocumentAppendResult
    {
        if ($source === $this) {
            throw new ValidationException('A document cannot be appended to itself.');
        }

        return $this->importDocument($source, DocumentPageSelection::all());
    }

    /**
     * Import selected pages from another in-memory kalle/pdf document.
     *
     * Imported pages become normal target-document pages without template re-application.
     * Page-local content and links are imported; document-level outlines from the source
     * document are intentionally not imported in this milestone.
     *
     * @throws ValidationException
     */
    public function importDocument(
        Document $source,
        DocumentPageSelection $selection,
        ?DocumentImportPlacement $placement = null
    ): DocumentAppendResult {
        if ($source === $this) {
            throw new ValidationException('A document cannot be imported into itself.');
        }

        $selectedPages = $this->resolveSelectedDocumentPages($source, $selection);

        if ($selectedPages === []) {
            return new DocumentAppendResult(0, null, null);
        }

        /** @var array<int, Page> $pageMap */
        $pageMap = [];
        $importedPages = [];

        // Create all imported pages first so internal page/page+y/anchor links can be remapped.
        foreach ($selectedPages as $selectedPage) {
            $importedPage = $this->createBoundPage($selectedPage->size(), false);
            $pageMap[spl_object_id($selectedPage)] = $importedPage;
            $importedPages[] = $importedPage;
        }

        foreach ($selectedPages as $index => $selectedPage) {
            $importedPages[$index]->replaceRenderableState(
                $this->importPageOperations($selectedPage, $source),
                $this->importPageLinks(
                    $selectedPage,
                    $pageMap,
                    'The source document contains an anchor link target outside the selected import set.',
                    'The source document contains a page link target outside the selected import set.'
                )
            );
        }

        $insertionIndex = $this->resolveDocumentImportInsertionIndex($placement ?? DocumentImportPlacement::end());
        array_splice($this->pages, $insertionIndex, 0, $importedPages);

        return new DocumentAppendResult(
            count($importedPages),
            $importedPages[0],
            $importedPages[count($importedPages) - 1]
        );
    }

    /**
     * Extract selected pages into a fresh in-memory document.
     *
     * The extracted document starts empty at the document level: metadata, outlines and
     * default page templates are not copied automatically in this milestone.
     *
     * @throws ValidationException
     */
    public function extractPages(DocumentPageSelection $selection): Document
    {
        $selectedPages = $this->resolveSelectedDocumentPages($this, $selection);

        if ($selectedPages === []) {
            throw new ValidationException(
                'The provided document page selection does not match any existing pages in the source document.'
            );
        }

        $extracted = new self();
        $extracted->importDocument($this, $selection);

        return $extracted;
    }

    /**
     * Merge multiple same-library and external-PDF sources in caller-provided order.
     *
     * This helper is intentionally a thin orchestrator over appendDocument() and importPdf().
     * It is fail-fast and does not roll back sources already merged before a later source fails.
     *
     * @throws InvalidPdfException
     * @throws UnsupportedPdfException
     * @throws ValidationException
     */
    public function merge(MergeSource ...$sources): MergeResult
    {
        $sources = array_values($sources);
        $this->assertMergeSources($sources);

        if ($sources === []) {
            return new MergeResult(0, 0, null, null);
        }

        $sourcesMerged = 0;
        $pagesAppended = 0;
        $firstAppendedPage = null;
        $lastAppendedPage = null;

        foreach ($sources as $source) {
            $result = $this->mergeSource($source);

            if ($firstAppendedPage === null && $result->firstAppendedPage() !== null) {
                $firstAppendedPage = $result->firstAppendedPage();
            }

            if ($result->lastAppendedPage() !== null) {
                $lastAppendedPage = $result->lastAppendedPage();
            }

            $pagesAppended += $result->pagesAppended();
            ++$sourcesMerged;
        }

        return new MergeResult(
            $sourcesMerged,
            $pagesAppended,
            $firstAppendedPage,
            $lastAppendedPage
        );
    }

    /**
     * Append all pages from an external PDF file on disk.
     *
     * Imported pages preserve page size and page visuals as opaque imported-page layers.
     * Source annotations, outlines and other interactive source structures are intentionally
     * not imported in this milestone.
     *
     * @throws InvalidPdfException
     * @throws UnsupportedPdfException
     */
    public function appendPdf(string $path): PdfAppendResult
    {
        return $this->importPdf($path, PdfPageSelection::all());
    }

    /**
     * Import selected pages from an external PDF file and place them at the requested position.
     *
     * Imported pages preserve page size and page visuals as opaque imported-page layers.
     * Source annotations, outlines and other interactive source structures are intentionally
     * not imported in this milestone.
     *
     * @throws InvalidPdfException
     * @throws UnsupportedPdfException
     * @throws ValidationException
     */
    public function importPdf(
        string $path,
        PdfPageSelection $selection,
        ?PdfImportPlacement $placement = null
    ): PdfAppendResult {
        $importedPageAssets = (new PdfFileImporter())->importFromPath($path);
        $selectedPositions = $selection->resolvePositions(count($importedPageAssets));

        if ($selectedPositions === []) {
            return new PdfAppendResult(0, null, null);
        }

        $importedPages = [];

        foreach ($selectedPositions as $position) {
            $importedPageAsset = $importedPageAssets[$position - 1] ?? null;

            if ($importedPageAsset === null) {
                throw new ValidationException(sprintf(
                    'The provided PDF page selection references page %d, but the source PDF contains only %d pages.',
                    $position,
                    count($importedPageAssets)
                ));
            }

            $page = $this->createBoundPage($importedPageAsset->size(), false);
            $page->replaceRenderableState(
                [new DrawImportedPdfPageOperation($this->importedPdfAssets->importAsset($importedPageAsset))],
                []
            );
            $importedPages[] = $page;
        }

        $insertionIndex = $this->resolvePdfImportInsertionIndex($placement ?? PdfImportPlacement::end());
        array_splice($this->pages, $insertionIndex, 0, $importedPages);

        return new PdfAppendResult(
            count($importedPages),
            $importedPages[0],
            $importedPages[count($importedPages) - 1]
        );
    }

    /**
     * Move an existing page before another existing document page.
     *
     * @throws ValidationException
     */
    public function movePageBefore(Page $page, Page $referencePage): self
    {
        if ($page === $referencePage) {
            throw new ValidationException('A page cannot be moved relative to itself.');
        }

        $pageIndex = $this->pageIndexOf($page, 'The provided page does not belong to this document.');
        $referenceIndex = $this->pageIndexOf(
            $referencePage,
            'The provided reference page does not belong to this document.'
        );
        $movedPage = $this->pages[$pageIndex];
        array_splice($this->pages, $pageIndex, 1);

        if ($pageIndex < $referenceIndex) {
            --$referenceIndex;
        }

        array_splice($this->pages, $referenceIndex, 0, [$movedPage]);

        return $this;
    }

    /**
     * Move an existing page after another existing document page.
     *
     * @throws ValidationException
     */
    public function movePageAfter(Page $page, Page $referencePage): self
    {
        if ($page === $referencePage) {
            throw new ValidationException('A page cannot be moved relative to itself.');
        }

        $pageIndex = $this->pageIndexOf($page, 'The provided page does not belong to this document.');
        $referenceIndex = $this->pageIndexOf(
            $referencePage,
            'The provided reference page does not belong to this document.'
        );
        $movedPage = $this->pages[$pageIndex];
        array_splice($this->pages, $pageIndex, 1);

        if ($pageIndex < $referenceIndex) {
            --$referenceIndex;
        }

        array_splice($this->pages, $referenceIndex + 1, 0, [$movedPage]);

        return $this;
    }

    /**
     * Remove an existing page from the document order.
     *
     * Removal is explicit and eager on document structure only: surviving pages keep their
     * identity and content, while the removed page becomes detached from future document
     * structure operations. Deletion is rejected if surviving internal navigation would still
     * target the removed page or anchors on it.
     *
     * @throws ValidationException
     */
    public function removePage(Page $page): self
    {
        $pageIndex = $this->pageIndexOf($page, 'The provided page does not belong to this document.');
        $this->assertPageCanBeRemoved($page);
        array_splice($this->pages, $pageIndex, 1);
        $page->markDetached();

        return $this;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /**
     * Register an embedded TrueType font for later text drawing.
     *
     * A file can be registered with the characters it shows, as the `unicode-range` of a CSS `@font-face` rule
     * limits a font file, as [from, to] pairs of code points. The font then takes no character outside them,
     * neither as it is nor decomposed into parts that lie inside them, so the text goes on to the next font
     * of its chain. The same file under other ranges is another font.
     *
     * A variable font is registered with the value on each of its axes, by its tag, such as
     * `['wght' => 700.0, 'opsz' => 12.0]`. The font then stands at that location, as a browser shows it with
     * these settings: its advances, metrics and outlines carry the variation, and its layout is the one that
     * applies there. A value is limited to the range of its axis, and an axis without a value stands at its
     * default. Without values the font is its default instance. The same file at another location is another
     * font. {@see fontVariationAxes()} tells the axes of a font.
     *
     * @param null|array<array-key, mixed> $characterRanges the characters the file shows, as [from, to] pairs; null for every character it has
     * @param array<array-key, mixed> $axisValues the value on each axis of a variable font, by tag, in the units of the font
     *
     * @throws InvalidFontException
     * @throws UnsupportedFontException
     * @throws ValidationException
     */
    public function registerFont(string $path, ?array $characterRanges = null, array $axisValues = []): Font
    {
        return new Font(
            FontReference::embedded($this->fontAssets->resolvePath(
                $path,
                self::characterRanges($characterRanges),
                self::axisValues($axisValues)
            )),
            $this->contextId
        );
    }

    /**
     * Register an embedded TrueType font as a fallback for every text of this document.
     *
     * A character that the selected font does not cover is taken from the first registered fallback font
     * that has it. Registering the same file again keeps its position in the chain.
     *
     * @param null|array<array-key, mixed> $characterRanges the characters the file shows, as [from, to] pairs, see {@see registerFont()}
     * @param array<array-key, mixed> $axisValues the value on each axis of a variable font, by tag, see {@see registerFont()}
     *
     * @throws InvalidFontException
     * @throws UnsupportedFontException
     * @throws ValidationException
     */
    public function registerFallbackFont(string $path, ?array $characterRanges = null, array $axisValues = []): Font
    {
        $reference = $this->fontAssets->resolvePath($path, self::characterRanges($characterRanges), self::axisValues($axisValues));
        $this->fontAssets->addFallbackFont($reference);

        return new Font(
            FontReference::embedded($reference),
            $this->contextId
        );
    }

    /**
     * The variation axes of a registered font: for each, by its tag, the smallest value, the default and the
     * largest one in the units of the font, and whether the font hides the axis from a user. A font that is
     * not variable has none.
     *
     * @throws ValidationException
     *
     * @return array<string, array{minimum:float, default:float, maximum:float, hidden:bool}>
     */
    public function fontVariationAxes(Font $font): array
    {
        if ($font->documentContextId() !== $this->contextId) {
            throw new ValidationException('The provided font was registered on a different document.');
        }

        return $this->fontAssets->variationAxesOf($this->fontAssets->fontFor($font->reference()->embeddedFont()));
    }

    /**
     * @param array<array-key, mixed> $characterRanges
     *
     * @throws ValidationException
     */
    private static function characterRanges(?array $characterRanges): ?CharacterRanges
    {
        return $characterRanges === null ? null : CharacterRanges::of($characterRanges);
    }

    /**
     * @param array<array-key, mixed> $axisValues
     *
     * @throws ValidationException
     */
    private static function axisValues(array $axisValues): ?VariationAxisValues
    {
        return $axisValues === [] ? null : VariationAxisValues::of($axisValues);
    }

    /**
     * Choose what happens to a character that neither the selected font nor any fallback font covers.
     */
    public function setUnsupportedTextBehavior(UnsupportedTextBehavior $behavior): self
    {
        $this->fontAssets->setUnsupportedTextBehavior($behavior);

        return $this;
    }

    /**
     * Vertical metrics of a registered font, or of the built-in Helvetica when no font is given.
     *
     * @throws ValidationException
     */
    public function fontMetrics(?Font $font = null): FontMetrics
    {
        if ($font !== null && $font->documentContextId() !== $this->contextId) {
            throw new ValidationException('The provided font was registered on a different document.');
        }

        $metrics = (new FontMetricsResolver($this->fontAssets->snapshot()))->resolve(
            $font?->reference() ?? FontReference::helvetica()
        );

        return new FontMetrics(
            $metrics->ascent() / 1000,
            $metrics->descent() / 1000,
            $metrics->lineGap() / 1000,
            $metrics->capHeight() / 1000,
            $metrics->xHeight() === null ? null : $metrics->xHeight() / 1000,
            $metrics->underlinePosition() / 1000,
            $metrics->underlineThickness() / 1000,
            $metrics->strikeoutPosition() / 1000,
            $metrics->strikeoutThickness() / 1000,
            self::lineMetrics($metrics->hheaLineMetrics()),
            self::lineMetrics($metrics->typoLineMetrics()),
            self::lineMetrics($metrics->winLineMetrics())
        );
    }

    /**
     * @param null|array{ascent:int, descent:int, lineGap:int} $values per 1000 em
     */
    private static function lineMetrics(?array $values): ?LineMetrics
    {
        return $values === null
            ? null
            : new LineMetrics($values['ascent'] / 1000, $values['descent'] / 1000, $values['lineGap'] / 1000);
    }

    /**
     * Measure text width in PDF points with the same font resolution that rendering uses.
     *
     * Character spacing is counted between characters only, so the width never includes spacing after the
     * last character.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function measureTextWidth(string $text, float $fontSize, ?TextOptions $options = null): float
    {
        $this->assertPositiveFinite($fontSize, 'Font size');

        return (new TextMeasurer($this->fontAssets->snapshot()))->measure(
            $this->textRun($text, $options),
            $fontSize,
            $options?->characterSpacing() ?? 0.0
        );
    }

    /**
     * Measure a text once and give the width of every piece of it, for a consumer that lays the text out itself.
     *
     * The positions name the start of the text, the place behind every character and its end, and the width
     * between two of them is that of the piece in between with the kerning and the ligatures at its ends as the
     * whole text shapes them. So a line broken out of the text is as wide as its part of the text, as it is
     * with the text blocks of the library. Character spacing lies between the characters of a piece only.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function measureTextPositions(string $text, float $fontSize, ?TextOptions $options = null): TextPositions
    {
        $this->assertPositiveFinite($fontSize, 'Font size');

        return (new TextMeasurer($this->fontAssets->snapshot()))->positions(
            $this->textRun($text, $options),
            $fontSize,
            self::characterBoundaries($text),
            $options?->characterSpacing() ?? 0.0
        );
    }

    /**
     * The text with the fonts of its options, which all belong to this document.
     *
     * @throws ValidationException
     */
    private function textRun(string $text, ?TextOptions $options): TextRun
    {
        $font = $options?->font();
        $fallbackFonts = $options?->fallbackFonts() ?? [];

        foreach ($fallbackFonts as $fallbackFont) {
            if ($fallbackFont->documentContextId() !== $this->contextId) {
                throw new ValidationException('The provided font was registered on a different document.');
            }
        }

        if ($font !== null && $font->documentContextId() !== $this->contextId) {
            throw new ValidationException('The provided font was registered on a different document.');
        }

        return new TextRun(
            $text,
            $font?->reference() ?? FontReference::helvetica(),
            $options?->language() ?? '',
            $options?->features() ?? [],
            array_map(static fn (Font $fallbackFont): FontReference => $fallbackFont->reference(), $fallbackFonts)
        );
    }

    /**
     * The byte offset of the start of the text, of the place behind every character and of its end. A byte
     * that continues a character has its two highest bits set, so a character starts behind every other byte.
     *
     * @return list<int>
     */
    private static function characterBoundaries(string $text): array
    {
        $offsets = [0];
        $length = strlen($text);

        for ($offset = 1; $offset < $length; ++$offset) {
            if ((ord($text[$offset]) & 0xC0) !== 0x80) {
                $offsets[] = $offset;
            }
        }

        if ($length > 0) {
            $offsets[] = $length;
        }

        return $offsets;
    }

    /**
     * Set the default static page template for pages created from now on.
     */
    public function setDefaultPageTemplate(PageTemplate $template): self
    {
        $this->defaultPageTemplate = $template;

        return $this;
    }

    /**
     * Add eager document outlines/bookmarks for the current document structure.
     *
     * Outlines are stored in insertion order and resolved against the document's current page
     * set during snapshot building. Internal page targets must belong to this document.
     *
     * @throws ValidationException
     */
    public function addOutline(OutlineItem ...$items): self
    {
        foreach ($items as $item) {
            $this->assertValidOutlineItem($item);
            $this->outlines[] = $item;
        }

        return $this;
    }

    /**
     * Render a visible table of contents from the current outline tree into the provided page region.
     *
     * The helper is eager and explicit: it renders text and clickable link regions directly onto
     * the provided page. Long tables of contents can be continued manually on later pages through
     * {@see continueOutlineTableOfContents()}.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function drawOutlineTableOfContents(
        Page $page,
        FlowRegion $region,
        ?TableOfContentsOptions $options = null
    ): TableOfContentsResult {
        $this->assertOwnsPage($page, 'The provided table of contents page does not belong to this document.');

        if ($this->outlines === []) {
            throw new ValidationException('The document does not contain any outline entries to render in a table of contents.');
        }

        $options ??= TableOfContentsOptions::default();
        $this->assertCompatibleTextOptions($options->textOptions());
        $entries = $this->flattenTableOfContentsEntries($this->outlines, $this->currentPagePositions());
        $pageNumberColumnWidth = $this->tableOfContentsLayouter()->pageNumberColumnWidth($entries, $options);

        return $this->renderOutlineTableOfContentsFragment(
            $page,
            $region,
            $entries,
            $options,
            true,
            $pageNumberColumnWidth
        );
    }

    /**
     * Continue a previously fragmented visible table of contents on another explicit page/region.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function continueOutlineTableOfContents(
        TableOfContentsContinuation $continuation,
        Page $page,
        FlowRegion $region
    ): TableOfContentsResult {
        $this->assertOwnsPage($page, 'The provided table of contents page does not belong to this document.');

        if ($continuation->documentContextId() !== $this->contextId) {
            throw new ValidationException('The provided table of contents continuation belongs to a different document.');
        }

        $this->assertCompatibleTextOptions($continuation->options()->textOptions());

        return $this->renderOutlineTableOfContentsFragment(
            $page,
            $region,
            $continuation->remainingEntries(),
            $continuation->options(),
            false,
            $continuation->pageNumberColumnWidth()
        );
    }

    /**
     * Insert enough visible TOC pages before the provided reference page and render the current
     * outline tree into them eagerly once the final TOC page count has stabilized.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function insertOutlineTableOfContentsBefore(
        Page $referencePage,
        TableOfContentsPagePlan $plan,
        ?TableOfContentsOptions $options = null
    ): TableOfContentsInsertionResult {
        $this->assertOwnsPage(
            $referencePage,
            'The provided table of contents reference page does not belong to this document.'
        );

        if ($this->outlines === []) {
            return new TableOfContentsInsertionResult(0, null, null, null);
        }

        $options ??= TableOfContentsOptions::default();
        $this->assertCompatibleTextOptions($options->textOptions());

        $stablePageCount = $this->stabilizeOutlineTableOfContentsPageCount($referencePage, $plan, $options);
        $tocPages = [];

        for ($index = 0; $index < $stablePageCount; ++$index) {
            $tocPages[] = $this->insertPageBefore($referencePage, $referencePage->size());
        }

        $entries = $this->flattenTableOfContentsEntries($this->outlines, $this->currentPagePositions());
        $pageNumberColumnWidth = $this->tableOfContentsLayouter()->pageNumberColumnWidth($entries, $options);
        $lastResult = $this->renderOutlineTableOfContentsFragment(
            $tocPages[0],
            $plan->firstRegion(),
            $entries,
            $options,
            true,
            $pageNumberColumnWidth
        );

        for ($index = 1; $index < $stablePageCount; ++$index) {
            $continuation = $lastResult->continuation();

            if ($continuation === null) {
                throw new ValidationException(
                    'The table of contents insertion plan stabilized to more pages than were required for final rendering.'
                );
            }

            $lastResult = $this->renderOutlineTableOfContentsFragment(
                $tocPages[$index],
                $plan->continuationRegion(),
                $continuation->remainingEntries(),
                $options,
                false,
                $pageNumberColumnWidth
            );
        }

        if ($lastResult->continuation() !== null) {
            throw new ValidationException(
                'The table of contents insertion plan stabilized to fewer pages than were required for final rendering.'
            );
        }

        return new TableOfContentsInsertionResult(
            $stablePageCount,
            $tocPages[0],
            $tocPages[count($tocPages) - 1],
            $lastResult->finalY()
        );
    }

    /**
     * Stamp page numbers onto the pages that currently exist in this document.
     *
     * Numbering is eager and explicit: the generated text is appended to the current page
     * content immediately. Running the helper again will stamp additional numbering text.
     *
     * @throws InvalidDocumentException
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function numberPages(PageNumberRegion $region, ?PageNumberOptions $options = null): PageNumberResult
    {
        if ($this->pages === []) {
            throw new InvalidDocumentException('A document must contain at least one page before pages can be numbered.');
        }

        $options ??= PageNumberOptions::startingAt(1);
        $this->assertPositiveFinite($options->fontSize(), 'Page number font size');
        $pages = $this->pages;
        $selectedPositions = $options->selection()->resolvePositions(count($pages));
        $selectedPageCount = count($selectedPositions);
        $currentNumber = $options->startingNumber();

        foreach ($selectedPositions as $position) {
            $page = $pages[$position - 1];
            $label = $this->formatPageNumberLabel($currentNumber, $selectedPageCount, $options);
            $labelWidth = $this->measureTextWidth($label, $options->fontSize(), $options->textOptions());
            $page->drawText(
                $label,
                round($region->x() + $this->alignmentOffset($region, $labelWidth), 4),
                $region->y(),
                $options->fontSize(),
                $options->textOptions()
            );
            ++$currentNumber;
        }

        return new PageNumberResult($selectedPageCount, $options->startingNumber(), $currentNumber - 1);
    }

    /**
     * Flow one wrapped text block across the start page and auto-created continuation pages.
     *
     * The first region is rendered on the provided start page. If content remains, new pages
     * are inserted after the last used flow page and reuse the continuation region until the
     * block is fully rendered.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function flowTextBlock(
        string $text,
        Page $startPage,
        TextFlowPlan $plan,
        ?TextBlockOptions $options = null
    ): TextFlowResult {
        $this->assertOwnsPage($startPage);

        $firstRegion = $plan->firstRegion();
        $firstResult = $startPage->drawTextBlockFragment(
            $text,
            $firstRegion->x(),
            $firstRegion->y(),
            $firstRegion->width(),
            $firstRegion->height(),
            $options
        );

        $pagesUsed = $firstResult->lineCount() > 0 ? 1 : 0;
        $pagesCreated = 0;
        $totalLineCount = $firstResult->lineCount();
        $lastPage = $startPage;
        $finalBaselineY = $firstResult->finalBaselineY();
        $continuation = $firstResult->continuation();

        while ($continuation !== null) {
            $continuationRegion = $plan->continuationRegion();

            if (!$this->regionCanFitSingleLine($continuationRegion, $continuation)) {
                throw new ValidationException(
                    'The continuation flow region cannot fit even a single line with the current text block options.'
                );
            }

            $lastPage = $this->insertPageAfter($lastPage, $startPage->size());
            ++$pagesCreated;
            $continuationResult = $lastPage->continueTextBlockFragment(
                $continuation,
                $continuationRegion->x(),
                $continuationRegion->y(),
                $continuationRegion->height()
            );

            if ($continuationResult->lineCount() === 0) {
                throw new ValidationException(
                    'The continuation flow region cannot fit even a single line with the current text block options.'
                );
            }

            ++$pagesUsed;
            $totalLineCount += $continuationResult->lineCount();
            $finalBaselineY = $continuationResult->finalBaselineY();
            $continuation = $continuationResult->continuation();
        }

        return new TextFlowResult(
            true,
            $pagesUsed,
            $pagesCreated,
            $lastPage,
            $finalBaselineY,
            $totalLineCount
        );
    }

    /**
     * Flow one table across the start page and auto-created continuation pages.
     *
     * The first region is rendered on the provided start page. If rows remain, new pages are
     * inserted after the last used flow page and reuse the continuation region until the table
     * is fully rendered. Continuation fragments reuse the current table-fragment behavior,
     * including repeated single-header rendering and atomic body-row boundaries.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function flowTable(
        Table $table,
        Page $startPage,
        TableFlowPlan $plan,
        ?TableOptions $options = null
    ): TableFlowResult {
        $this->assertOwnsPage($startPage);

        $firstRegion = $plan->firstRegion();
        $firstResult = $startPage->drawTableFragment(
            $table,
            $firstRegion->x(),
            $firstRegion->y(),
            $firstRegion->width(),
            $firstRegion->height(),
            $options
        );

        $pagesUsed = $firstResult->height() > 0.0 ? 1 : 0;
        $pagesCreated = 0;
        $totalRowCount = $firstResult->rowCount();
        $headerRendered = $firstResult->headerRendered();
        $lastPage = $startPage;
        $finalY = $firstResult->finalY();
        $continuation = $firstResult->continuation();

        while ($continuation !== null) {
            $continuationRegion = $plan->continuationRegion();

            if (!$this->regionCanFitSingleTableRow($continuationRegion, $continuation)) {
                throw new ValidationException(
                    'The continuation table flow region cannot fit the repeated header and at least one body row.'
                );
            }

            $lastPage = $this->insertPageAfter($lastPage, $startPage->size());
            ++$pagesCreated;
            $continuationResult = $lastPage->continueTableFragment(
                $continuation,
                $continuationRegion->x(),
                $continuationRegion->y(),
                $continuationRegion->height()
            );

            if ($continuationResult->rowCount() === 0) {
                throw new ValidationException(
                    'The continuation table flow region cannot fit the repeated header and at least one body row.'
                );
            }

            ++$pagesUsed;
            $totalRowCount += $continuationResult->rowCount();
            $headerRendered = $headerRendered || $continuationResult->headerRendered();
            $finalY = $continuationResult->finalY();
            $continuation = $continuationResult->continuation();
        }

        return new TableFlowResult(
            true,
            $pagesUsed,
            $pagesCreated,
            $lastPage,
            $finalY,
            $totalRowCount,
            $headerRendered
        );
    }

    /**
     * Flow an ordered vertical sequence of content blocks across the start page and auto-created
     * continuation pages.
     *
     * The first region is consumed from top to bottom on the provided start page. If a block no
     * longer fits into the remaining height, the helper reuses the block's existing fragment path
     * on auto-created continuation pages using the repeated continuation region.
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    public function flowContent(
        ContentSequence $content,
        Page $startPage,
        ContentFlowPlan $plan
    ): ContentFlowResult {
        $this->assertOwnsPage($startPage);

        $currentPage = $startPage;
        $currentRegion = $plan->firstRegion();
        $currentTop = $currentRegion->y();
        $remainingHeight = $currentRegion->height();
        $pagesCreated = 0;
        $blocksCompleted = 0;
        $lastPage = $startPage;
        /** @var array<int, true> $usedPages */
        $usedPages = [];

        foreach ($content->blocks() as $block) {
            if ($block instanceof SpacerBlock) {
                while ($block->value() > ($remainingHeight + 0.0001)) {
                    if ($block->value() > ($plan->continuationRegion()->height() + 0.0001)) {
                        throw new ValidationException(
                            'The continuation content flow region cannot fit the current spacer block.'
                        );
                    }

                    [$currentPage, $currentRegion, $currentTop, $remainingHeight] = $this->advanceContentFlowPage(
                        $lastPage,
                        $startPage->size(),
                        $plan->continuationRegion()
                    );
                    $lastPage = $currentPage;
                    ++$pagesCreated;
                }

                $usedPages[spl_object_id($currentPage)] = true;
                $currentTop = round($currentTop - $block->value(), 4);
                $remainingHeight = round($remainingHeight - $block->value(), 4);
                ++$blocksCompleted;

                continue;
            }

            if ($block instanceof TextContentBlock) {
                [$currentPage, $currentRegion, $currentTop, $remainingHeight, $lastPage, $pagesCreated] =
                    $this->flowTextContentBlock(
                        $block,
                        $currentPage,
                        $currentRegion,
                        $currentTop,
                        $remainingHeight,
                        $plan->continuationRegion(),
                        $startPage->size(),
                        $lastPage,
                        $pagesCreated,
                        $usedPages
                    );

                ++$blocksCompleted;

                continue;
            }

            if ($block instanceof ImageContentBlock) {
                [$currentPage, $currentRegion, $currentTop, $remainingHeight, $lastPage, $pagesCreated] =
                    $this->flowImageContentBlock(
                        $block,
                        $currentPage,
                        $currentRegion,
                        $currentTop,
                        $remainingHeight,
                        $plan->continuationRegion(),
                        $startPage->size(),
                        $lastPage,
                        $pagesCreated,
                        $usedPages
                    );

                ++$blocksCompleted;

                continue;
            }

            if ($block instanceof TableContentBlock) {
                [$currentPage, $currentRegion, $currentTop, $remainingHeight, $lastPage, $pagesCreated] =
                    $this->flowTableContentBlock(
                        $block,
                        $currentPage,
                        $currentRegion,
                        $currentTop,
                        $remainingHeight,
                        $plan->continuationRegion(),
                        $startPage->size(),
                        $lastPage,
                        $pagesCreated,
                        $usedPages
                    );

                ++$blocksCompleted;

                continue;
            }

            throw new ValidationException('Unsupported content block encountered during mixed-content flow.');
        }

        return new ContentFlowResult(
            true,
            count($usedPages),
            $pagesCreated,
            $lastPage,
            $currentTop,
            $blocksCompleted
        );
    }

    /**
     * Set the document title for the PDF /Info dictionary.
     */
    public function setTitle(string $title): self
    {
        $this->metadata = $this->metadata->withTitle($title);

        return $this;
    }

    /**
     * Set the document author for the PDF /Info dictionary.
     */
    public function setAuthor(string $author): self
    {
        $this->metadata = $this->metadata->withAuthor($author);

        return $this;
    }

    /**
     * Set the document subject for the PDF /Info dictionary.
     */
    public function setSubject(string $subject): self
    {
        $this->metadata = $this->metadata->withSubject($subject);

        return $this;
    }

    /**
     * Set document keywords for the PDF /Info dictionary.
     */
    public function setKeywords(string $keywords): self
    {
        $this->metadata = $this->metadata->withKeywords($keywords);

        return $this;
    }

    /**
     * Render the document to PDF bytes.
     *
     * @throws InvalidDocumentException
     */
    public function output(): string
    {
        if ($this->pages === []) {
            throw new InvalidDocumentException('A document must contain at least one page before output can be generated.');
        }

        $definition = (new DocumentDefinitionBuilder())->build($this);

        return (new PdfWriter())->write($definition);
    }

    /**
     * Save the rendered PDF to a file path.
     *
     * @throws InvalidDocumentException
     * @throws WriteFailure
     */
    public function save(string $path): void
    {
        if ($path === '') {
            throw new WriteFailure('Output path must not be empty.');
        }

        if (is_dir($path)) {
            throw new WriteFailure(sprintf('Output path points to a directory, expected a file path: "%s".', $path));
        }

        $errorMessage = null;
        set_error_handler(static function (int $severity, string $message) use (&$errorMessage): bool {
            $errorMessage = $message;

            return true;
        });

        try {
            $bytes = file_put_contents($path, $this->output());
        } finally {
            restore_error_handler();
        }

        if ($bytes === false) {
            $message = sprintf('Unable to write PDF output to "%s".', $path);

            if ($errorMessage !== null) {
                $message .= sprintf(' %s', $errorMessage);
            }

            throw new WriteFailure($message);
        }
    }

    /**
     * @internal
     *
     * @return list<Page>
     */
    public function pages(): array
    {
        return $this->pages;
    }

    /**
     * @internal
     */
    public function metadata(): DocumentMetadata
    {
        return $this->metadata;
    }

    /**
     * @internal
     *
     * @return list<OutlineItem>
     */
    public function outlines(): array
    {
        return $this->outlines;
    }

    /**
     * @internal
     */
    public function imageAssetStore(): ImageAssetStore
    {
        return $this->imageAssets;
    }

    /**
     * @internal
     */
    public function fontAssetStore(): FontAssetStore
    {
        return $this->fontAssets;
    }

    /**
     * @internal
     */
    public function importedPdfAssetStore(): ImportedPdfPageAssetStore
    {
        return $this->importedPdfAssets;
    }

    private function createBoundPage(PageSize $size, bool $applyTemplate = true): Page
    {
        $page = new Page($size);
        $page->bindImageAssetStore($this->imageAssets);
        $page->bindFontAssetStore($this->fontAssets);
        $page->bindDocumentContextId($this->contextId);
        $page->bindPageMembership($this->pageMembership);

        if ($applyTemplate) {
            $this->defaultPageTemplate?->apply($page);
        }

        return $page;
    }

    private function createScratchPage(PageSize $size): Page
    {
        $page = new Page($size);
        $page->bindImageAssetStore($this->imageAssets);
        $page->bindFontAssetStore($this->fontAssets);
        $page->bindDocumentContextId($this->contextId);
        $page->bindPageMembership($this->pageMembership);

        return $page;
    }

    private function assertOwnsPage(
        Page $page,
        string $message = 'The provided start page does not belong to this document.'
    ): void {
        if (!in_array($page, $this->pages, true)) {
            throw new ValidationException($message);
        }
    }

    /**
     * @throws ValidationException
     */
    private function pageIndexOf(Page $page, string $message): int
    {
        $index = array_search($page, $this->pages, true);

        if (!is_int($index)) {
            throw new ValidationException($message);
        }

        return $index;
    }

    private function assertOwnsAnchor(Anchor $anchor): void
    {
        if ($anchor->documentContextId() !== $this->contextId || !in_array($anchor->page(), $this->pages, true)) {
            throw new ValidationException('The provided outline target anchor does not belong to this document.');
        }
    }

    private function assertValidOutlineItem(OutlineItem $item): void
    {
        $targetAnchor = $item->target()->anchorTarget();
        $targetPage = $item->target()->pageTarget();

        if ($targetAnchor !== null) {
            $this->assertOwnsAnchor($targetAnchor);
        }

        if ($targetPage !== null) {
            $this->assertOwnsPage($targetPage);
        }

        foreach ($item->children() as $child) {
            $this->assertValidOutlineItem($child);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertPageCanBeRemoved(Page $page): void
    {
        foreach ($this->pages as $candidatePage) {
            if ($candidatePage === $page) {
                continue;
            }

            foreach ($candidatePage->links() as $link) {
                $target = $link['target'];
                $targetAnchor = $target->anchorTarget();

                if ($targetAnchor !== null && $targetAnchor->page() === $page) {
                    throw new ValidationException(
                        'Cannot remove a page that still contains an anchor targeted by a surviving link.'
                    );
                }

                if ($target->pageTarget() === $page) {
                    throw new ValidationException(
                        'Cannot remove a page that is still targeted by a surviving link.'
                    );
                }
            }
        }

        foreach ($this->outlines as $item) {
            $this->assertOutlineDoesNotTargetRemovedPage($item, $page);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertOutlineDoesNotTargetRemovedPage(OutlineItem $item, Page $page): void
    {
        $targetAnchor = $item->target()->anchorTarget();

        if ($targetAnchor !== null && $targetAnchor->page() === $page) {
            throw new ValidationException(
                'Cannot remove a page that still contains an anchor targeted by a surviving outline item.'
            );
        }

        if ($item->target()->pageTarget() === $page) {
            throw new ValidationException(
                'Cannot remove a page that is still targeted by a surviving outline item.'
            );
        }

        foreach ($item->children() as $child) {
            $this->assertOutlineDoesNotTargetRemovedPage($child, $page);
        }
    }

    private function assertCompatibleTextOptions(?TextOptions $textOptions): void
    {
        $font = $textOptions?->font();

        if ($font !== null && $font->documentContextId() !== $this->contextId) {
            throw new ValidationException('The provided font was registered on a different document.');
        }
    }

    /**
     * @throws ValidationException
     */
    private function resolvePdfImportInsertionIndex(PdfImportPlacement $placement): int
    {
        if ($placement->isEnd()) {
            return count($this->pages);
        }

        $referencePage = $placement->referencePage();

        if ($referencePage === null) {
            throw new ValidationException('The provided PDF import placement is incomplete.');
        }

        $referenceIndex = $this->pageIndexOf(
            $referencePage,
            'The provided PDF import reference page does not belong to this document.'
        );

        if ($placement->isBefore()) {
            return $referenceIndex;
        }

        if ($placement->isAfter()) {
            return $referenceIndex + 1;
        }

        throw new ValidationException('The provided PDF import placement is not supported.');
    }

    /**
     * @throws ValidationException
     */
    private function resolveDocumentImportInsertionIndex(DocumentImportPlacement $placement): int
    {
        if ($placement->isEnd()) {
            return count($this->pages);
        }

        $referencePage = $placement->referencePage();

        if ($referencePage === null) {
            throw new ValidationException('The provided document import placement is incomplete.');
        }

        $referenceIndex = $this->pageIndexOf(
            $referencePage,
            'The provided document import reference page does not belong to this document.'
        );

        if ($placement->isBefore()) {
            return $referenceIndex;
        }

        if ($placement->isAfter()) {
            return $referenceIndex + 1;
        }

        throw new ValidationException('The provided document import placement is not supported.');
    }

    /**
     * @return list<Page>
     *
     * @throws ValidationException
     */
    private function resolveSelectedDocumentPages(Document $source, DocumentPageSelection $selection): array
    {
        $sourcePages = $source->pages();
        $selectedPositions = $selection->resolvePositions(count($sourcePages));

        if ($selectedPositions === []) {
            return [];
        }

        $selectedPages = [];

        foreach ($selectedPositions as $position) {
            $selectedPage = $sourcePages[$position - 1] ?? null;

            if ($selectedPage === null) {
                throw new ValidationException(sprintf(
                    'The provided document page selection references page %d, but the source document contains only %d pages.',
                    $position,
                    count($sourcePages)
                ));
            }

            $selectedPages[] = $selectedPage;
        }

        return $selectedPages;
    }

    /**
     * @param list<MergeSource> $sources
     *
     * @throws ValidationException
     */
    private function assertMergeSources(array $sources): void
    {
        foreach ($sources as $source) {
            if ($source->isDocument() && $source->documentSource() === $this) {
                throw new ValidationException('A document cannot be merged into itself.');
            }
        }
    }

    /**
     * @return DocumentAppendResult|PdfAppendResult
     *
     * @throws InvalidPdfException
     * @throws UnsupportedPdfException
     * @throws ValidationException
     */
    private function mergeSource(MergeSource $source): DocumentAppendResult|PdfAppendResult
    {
        if ($source->isDocument()) {
            $documentSource = $source->documentSource();

            if ($documentSource === null) {
                throw new ValidationException('The provided merge source is incomplete.');
            }

            return $this->appendDocument($documentSource);
        }

        if ($source->isPdf()) {
            $pdfPath = $source->pdfPath();
            $selection = $source->pdfSelection();

            if ($pdfPath === null || $selection === null) {
                throw new ValidationException('The provided merge source is incomplete.');
            }

            return $this->importPdf($pdfPath, $selection);
        }

        throw new ValidationException('The provided merge source is not supported.');
    }

    /**
     * @param array<int, Page> $pageMap
     * @return list<array{rect:LinkRect,target:LinkTarget}>
     *
     * @throws ValidationException
     */
    private function importPageLinks(
        Page $sourcePage,
        array $pageMap,
        string $missingAnchorTargetMessage = 'The source document contains an anchor link target that does not belong to the appended document.',
        string $missingPageTargetMessage = 'The source document contains a page link target that does not belong to the appended document.'
    ): array {
        return array_map(
            fn (array $link): array => [
                'rect' => LinkRect::of(
                    $link['rect']->x(),
                    $link['rect']->y(),
                    $link['rect']->width(),
                    $link['rect']->height()
                ),
                'target' => $this->importLinkTarget(
                    $link['target'],
                    $pageMap,
                    $missingAnchorTargetMessage,
                    $missingPageTargetMessage
                ),
            ],
            $sourcePage->links()
        );
    }

    /**
     * @return list<PageOperation>
     *
     * @throws ValidationException
     */
    private function importPageOperations(Page $sourcePage, Document $source): array
    {
        $this->importFallbackFonts($source);

        return array_map(
            fn (PageOperation $operation): PageOperation => $this->importPageOperation($operation, $source),
            $sourcePage->operations()
        );
    }

    /**
     * Imported pages keep rendering: the fallback fonts of the source are appended to this document's chain.
     */
    private function importFallbackFonts(Document $source): void
    {
        foreach ($source->fontAssetStore()->fallbackFonts() as $fallbackFont) {
            $this->fontAssets->addFallbackFont(
                $this->fontAssets->importAsset($source->fontAssetStore()->fontFor($fallbackFont))
            );
        }
    }

    /**
     * @throws ValidationException
     */
    private function importPageOperation(PageOperation $operation, Document $source): PageOperation
    {
        if ($operation instanceof DrawTextOperation) {
            return new DrawTextOperation(
                new TextRun(
                    $operation->textRun()->text(),
                    $this->importFontReference($operation->textRun()->font(), $source),
                    $operation->textRun()->language(),
                    $operation->textRun()->features(),
                    array_map(
                        fn (FontReference $fallbackFont): FontReference => $this->importFontReference($fallbackFont, $source),
                        $operation->textRun()->fallbackFonts()
                    )
                ),
                $operation->x(),
                $operation->y(),
                $operation->fontSize(),
                $operation->color(),
                $operation->underline(),
                $operation->strikethrough(),
                $operation->characterSpacing()
            );
        }

        if ($operation instanceof DrawLineOperation) {
            return new DrawLineOperation(
                $operation->x1(),
                $operation->y1(),
                $operation->x2(),
                $operation->y2(),
                $operation->strokeWidth(),
                $operation->style()
            );
        }

        if ($operation instanceof DrawRectOperation) {
            return new DrawRectOperation(
                $operation->x(),
                $operation->y(),
                $operation->width(),
                $operation->height(),
                $operation->strokeWidth(),
                $operation->style()
            );
        }

        if ($operation instanceof DrawImageOperation) {
            return new DrawImageOperation(
                $this->importImageReference($operation->image(), $source),
                $operation->x(),
                $operation->y(),
                $operation->width(),
                $operation->height()
            );
        }

        if ($operation instanceof DrawImportedPdfPageOperation) {
            return new DrawImportedPdfPageOperation(
                $this->importImportedPdfReference($operation->page(), $source)
            );
        }

        throw new ValidationException('The source document contains a page operation that cannot be imported safely.');
    }

    /**
     * @param array<int, Page> $pageMap
     *
     * @throws ValidationException
     */
    private function importLinkTarget(
        LinkTarget $target,
        array $pageMap,
        string $missingAnchorTargetMessage,
        string $missingPageTargetMessage
    ): LinkTarget {
        if ($target->isUrl()) {
            return LinkTarget::url($target->urlValue() ?? '');
        }

        $anchorTarget = $target->anchorTarget();

        if ($anchorTarget !== null) {
            $mappedPage = $pageMap[spl_object_id($anchorTarget->page())] ?? null;

            if ($mappedPage === null) {
                throw new ValidationException($missingAnchorTargetMessage);
            }

            return LinkTarget::pageAt($mappedPage, $target->pageY() ?? $anchorTarget->y());
        }

        $pageTarget = $target->pageTarget();

        if ($pageTarget === null) {
            throw new ValidationException(
                'The source document contains a page-local link target that cannot be imported safely.'
            );
        }

        $mappedPage = $pageMap[spl_object_id($pageTarget)] ?? null;

        if ($mappedPage === null) {
            throw new ValidationException($missingPageTargetMessage);
        }

        return $target->pageY() !== null
            ? LinkTarget::pageAt($mappedPage, $target->pageY())
            : LinkTarget::page($mappedPage);
    }

    /**
     * @throws ValidationException
     */
    private function importFontReference(FontReference $fontReference, Document $source): FontReference
    {
        if ($fontReference->isBuiltIn()) {
            return $fontReference;
        }

        return FontReference::embedded(
            $this->fontAssets->importAsset(
                $source->fontAssetStore()->fontFor($fontReference->embeddedFont())
            )
        );
    }

    private function importImageReference(ImageAssetReference $imageReference, Document $source): ImageAssetReference
    {
        return $this->imageAssets->importAsset($source->imageAssetStore()->imageFor($imageReference));
    }

    private function importImportedPdfReference(
        ImportedPdfPageAssetReference $pageReference,
        Document $source
    ): ImportedPdfPageAssetReference {
        return $this->importedPdfAssets->importAsset($source->importedPdfAssetStore()->pageFor($pageReference));
    }

    /**
     * @param list<OutlineItem> $items
     * @param array<int, int> $pagePositions
     * @return list<TableOfContentsEntry>
     */
    private function flattenTableOfContentsEntries(
        array $items,
        array $pagePositions,
        int $depth = 0
    ): array {
        $entries = [];

        foreach ($items as $item) {
            $entries[] = new TableOfContentsEntry(
                $item->title(),
                $depth,
                $item->target(),
                $this->resolveTableOfContentsPageNumberLabel($item->target(), $pagePositions)
            );

            array_push(
                $entries,
                ...$this->flattenTableOfContentsEntries($item->children(), $pagePositions, $depth + 1)
            );
        }

        return $entries;
    }

    /**
     * @return array<int, int>
     */
    private function currentPagePositions(): array
    {
        $positions = [];

        foreach ($this->pages as $index => $page) {
            $positions[spl_object_id($page)] = $index + 1;
        }

        return $positions;
    }

    /**
     * @param array<int, int> $pagePositions
     */
    private function resolveTableOfContentsPageNumberLabel(LinkTarget $target, array $pagePositions): ?string
    {
        if ($target->isUrl()) {
            return null;
        }

        $page = $target->pageTarget();

        if ($page === null) {
            return null;
        }

        $position = $pagePositions[spl_object_id($page)] ?? null;

        if ($position === null) {
            throw new InvalidDocumentException('An outline target page is not part of this document.');
        }

        return (string) $position;
    }

    /**
     * @param list<TableOfContentsEntry> $entries
     *
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    private function renderOutlineTableOfContentsFragment(
        Page $page,
        FlowRegion $region,
        array $entries,
        TableOfContentsOptions $options,
        bool $renderTitle,
        float $pageNumberColumnWidth
    ): TableOfContentsResult {
        $fragment = $this->tableOfContentsPaginator()->paginate(
            $entries,
            $region,
            $options,
            $renderTitle,
            $pageNumberColumnWidth
        );
        $currentTop = $region->y();

        if ($fragment->titleLayout() !== null) {
            $this->renderTableOfContentsTitle($page, $fragment->titleLayout(), $region, $options);
            $currentTop = round(
                $currentTop - ($fragment->titleLayout()->height() + TableOfContentsLayouter::TITLE_SPACING),
                4
            );
        }

        foreach ($fragment->rowLayouts() as $rowLayout) {
            $this->renderTableOfContentsRow($page, $rowLayout, $region, $currentTop, $options);
            $currentTop = round($currentTop - $rowLayout->height(), 4);
        }

        return new TableOfContentsResult(
            $fragment->entryCount(),
            $fragment->titleRendered(),
            $fragment->height(),
            $fragment->finalY(),
            $fragment->hasContinuation()
                ? new TableOfContentsContinuation(
                    $fragment->remainingEntries(),
                    $options,
                    $pageNumberColumnWidth,
                    $this->contextId
                )
                : null
        );
    }

    /**
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    private function renderTableOfContentsTitle(
        Page $page,
        TextBlockLayout $titleLayout,
        FlowRegion $region,
        TableOfContentsOptions $options
    ): void {
        $baselineY = round($region->y() - $options->titleFontSize(), 4);

        foreach ($titleLayout->lines() as $index => $line) {
            if ($line->text() === '') {
                continue;
            }

            $page->drawText(
                $line->text(),
                round($region->x() + $line->xOffset(), 4),
                round($baselineY - ($index * $titleLayout->lineHeight()), 4),
                $options->titleFontSize(),
                $options->textOptions()
            );
        }
    }

    /**
     * @throws ValidationException
     * @throws UnsupportedTextException
     */
    private function renderTableOfContentsRow(
        Page $page,
        TableOfContentsRowLayout $rowLayout,
        FlowRegion $region,
        float $rowTop,
        TableOfContentsOptions $options
    ): void {
        $baselineY = round($rowTop - $options->entryFontSize(), 4);
        $entry = $rowLayout->entry();
        $textX = round($region->x() + ($entry->depth() * $options->indentation()), 4);
        $lineHeight = $options->lineHeight() ?? round($options->entryFontSize() * 1.2, 4);

        foreach ($rowLayout->titleLines() as $index => $line) {
            if ($line->text() === '') {
                continue;
            }

            $page->drawText(
                $line->text(),
                round($textX + $line->xOffset(), 4),
                round($baselineY - ($index * $lineHeight), 4),
                $options->entryFontSize(),
                $options->textOptions()
            );
        }

        if ($rowLayout->leaderText() !== null && $rowLayout->leaderOffsetX() !== null) {
            $page->drawText(
                $rowLayout->leaderText(),
                round($region->x() + $rowLayout->leaderOffsetX(), 4),
                $baselineY,
                $options->entryFontSize(),
                $options->textOptions()
            );
        }

        if ($options->showPageNumbers() && $entry->pageNumberLabel() !== null) {
            $page->drawText(
                $entry->pageNumberLabel(),
                round($region->x() + $region->width() - $rowLayout->pageNumberWidth(), 4),
                $baselineY,
                $options->entryFontSize(),
                $options->textOptions()
            );
        }

        $page->addLink(
            LinkRect::of(
                $region->x(),
                round($rowTop - $rowLayout->height(), 4),
                $region->width(),
                $rowLayout->height()
            ),
            $entry->target()
        );
    }

    private function tableOfContentsLayouter(): TableOfContentsLayouter
    {
        $textMeasurer = new TextMeasurer($this->fontAssets->snapshot());

        return new TableOfContentsLayouter(new TextBlockLayouter($textMeasurer), $textMeasurer);
    }

    private function tableOfContentsPaginator(): TableOfContentsPaginator
    {
        return new TableOfContentsPaginator($this->tableOfContentsLayouter());
    }

    /**
     * @throws ValidationException
     */
    private function stabilizeOutlineTableOfContentsPageCount(
        Page $referencePage,
        TableOfContentsPagePlan $plan,
        TableOfContentsOptions $options
    ): int {
        $maxIterations = max(1, count($this->flattenTableOfContentsEntries($this->outlines, $this->currentPagePositions())));
        $assumedPageCount = 1;

        for ($iteration = 0; $iteration < $maxIterations; ++$iteration) {
            $entries = $this->flattenTableOfContentsEntries(
                $this->outlines,
                $this->pagePositionsWithInsertedPagesBefore($referencePage, $assumedPageCount)
            );
            $pageNumberColumnWidth = $this->tableOfContentsLayouter()->pageNumberColumnWidth($entries, $options);
            $requiredPageCount = $this->countTableOfContentsPages($entries, $plan, $options, $pageNumberColumnWidth);

            if ($requiredPageCount === $assumedPageCount) {
                return $requiredPageCount;
            }

            $assumedPageCount = $requiredPageCount;
        }

        throw new ValidationException(
            'The table of contents insertion plan could not be stabilized for the current document state.'
        );
    }

    /**
     * @param list<TableOfContentsEntry> $entries
     *
     * @throws ValidationException
     */
    private function countTableOfContentsPages(
        array $entries,
        TableOfContentsPagePlan $plan,
        TableOfContentsOptions $options,
        float $pageNumberColumnWidth
    ): int {
        $remainingEntries = $entries;
        $pageCount = 0;

        while ($remainingEntries !== []) {
            $fragment = $this->tableOfContentsPaginator()->paginate(
                $remainingEntries,
                $pageCount === 0 ? $plan->firstRegion() : $plan->continuationRegion(),
                $options,
                $pageCount === 0,
                $pageNumberColumnWidth
            );
            ++$pageCount;
            $remainingEntries = $fragment->remainingEntries();
        }

        return $pageCount;
    }

    /**
     * @return array<int, int>
     */
    private function pagePositionsWithInsertedPagesBefore(Page $referencePage, int $insertedPageCount): array
    {
        $referenceIndex = $this->pageIndexOf(
            $referencePage,
            'The provided table of contents reference page does not belong to this document.'
        );
        $positions = [];

        foreach ($this->pages as $index => $page) {
            $positions[spl_object_id($page)] = $index >= $referenceIndex
                ? $index + 1 + $insertedPageCount
                : $index + 1;
        }

        return $positions;
    }

    private function regionCanFitSingleLine(FlowRegion $region, TextBlockContinuation $continuation): bool
    {
        $options = $continuation->options();
        $padding = $options->padding() ?? Padding::zero();
        $lineHeight = $options->lineHeight() ?? round($options->fontSize() * 1.2, 4);
        $availableContentHeight = round($region->height() - $padding->vertical(), 4);

        return $availableContentHeight > 0.0
            && (int) floor(($availableContentHeight + 0.0001) / $lineHeight) > 0;
    }

    private function regionCanFitSingleTableRow(FlowRegion $region, TableContinuation $continuation): bool
    {
        $layout = $continuation->layout();
        $bodyRows = $layout->bodyRows();

        if ($bodyRows === []) {
            return true;
        }

        $requiredHeight = $bodyRows[0]->height();

        if ($layout->headerRow() !== null) {
            $requiredHeight = round($requiredHeight + $layout->headerRow()->height(), 4);
        }

        return $region->height() >= ($requiredHeight - 0.0001);
    }

    /**
     * @param array<int, true> $usedPages
     *
     * @return array{Page, FlowRegion, float, float, Page, int}
     */
    private function flowTextContentBlock(
        TextContentBlock $block,
        Page $currentPage,
        FlowRegion $currentRegion,
        float $currentTop,
        float $remainingHeight,
        FlowRegion $continuationRegion,
        PageSize $pageSize,
        Page $lastPage,
        int $pagesCreated,
        array &$usedPages
    ): array {
        while (
            $remainingHeight <= 0.0001
            || !$this->canRenderTextBlockInRegion(
                $block,
                FlowRegion::of($currentRegion->x(), $currentTop, $currentRegion->width(), $remainingHeight),
                $pageSize
            )
        ) {
            if (!$this->canRenderTextBlockInRegion($block, $continuationRegion, $pageSize)) {
                throw new ValidationException(
                    'The continuation content flow region cannot fit the current text block.'
                );
            }

            [$currentPage, $currentRegion, $currentTop, $remainingHeight] = $this->advanceContentFlowPage(
                $lastPage,
                $pageSize,
                $continuationRegion
            );
            $lastPage = $currentPage;
            ++$pagesCreated;
        }

        $result = $currentPage->drawTextBlockFragment(
            $block->text(),
            $currentRegion->x(),
            $this->textBaselineForTop($currentTop, $block->options()),
            $currentRegion->width(),
            $remainingHeight,
            $block->options()
        );

        if ($result->lineCount() > 0) {
            $usedPages[spl_object_id($currentPage)] = true;
            $currentTop = round($currentTop - $result->outerHeight(), 4);
            $remainingHeight = round($remainingHeight - $result->outerHeight(), 4);
        }

        $continuation = $result->continuation();

        while ($continuation !== null) {
            if (!$this->canRenderTextContinuationInRegion($continuation, $continuationRegion, $pageSize)) {
                throw new ValidationException(
                    'The continuation content flow region cannot fit the current text block.'
                );
            }

            [$currentPage, $currentRegion, $currentTop, $remainingHeight] = $this->advanceContentFlowPage(
                $lastPage,
                $pageSize,
                $continuationRegion
            );
            $lastPage = $currentPage;
            ++$pagesCreated;

            $continuationResult = $currentPage->continueTextBlockFragment(
                $continuation,
                $currentRegion->x(),
                $this->textBaselineForTop($currentTop, $continuation->options()),
                $currentRegion->height()
            );

            if ($continuationResult->lineCount() === 0) {
                throw new ValidationException(
                    'The continuation content flow region cannot fit the current text block.'
                );
            }

            $usedPages[spl_object_id($currentPage)] = true;
            $currentTop = round($currentTop - $continuationResult->outerHeight(), 4);
            $remainingHeight = round($currentRegion->height() - $continuationResult->outerHeight(), 4);
            $continuation = $continuationResult->continuation();
        }

        return [$currentPage, $currentRegion, $currentTop, $remainingHeight, $lastPage, $pagesCreated];
    }

    /**
     * @param array<int, true> $usedPages
     *
     * @return array{Page, FlowRegion, float, float, Page, int}
     */
    private function flowImageContentBlock(
        ImageContentBlock $block,
        Page $currentPage,
        FlowRegion $currentRegion,
        float $currentTop,
        float $remainingHeight,
        FlowRegion $continuationRegion,
        PageSize $pageSize,
        Page $lastPage,
        int $pagesCreated,
        array &$usedPages
    ): array {
        while (
            $remainingHeight <= 0.0001
            || !$this->canRenderImageInRegion(
                $block,
                FlowRegion::of($currentRegion->x(), $currentTop, $currentRegion->width(), $remainingHeight)
            )
        ) {
            if (!$this->canRenderImageInRegion($block, $continuationRegion)) {
                throw new ValidationException(
                    'The continuation content flow region cannot fit the current image block.'
                );
            }

            [$currentPage, $currentRegion, $currentTop, $remainingHeight] = $this->advanceContentFlowPage(
                $lastPage,
                $pageSize,
                $continuationRegion
            );
            $lastPage = $currentPage;
            ++$pagesCreated;
        }

        $placement = $this->resolveImageBlockPlacement(
            $block,
            FlowRegion::of($currentRegion->x(), $currentTop, $currentRegion->width(), $remainingHeight)
        );

        $currentPage->drawImage(
            $block->path(),
            $placement->x(),
            $placement->y(),
            $placement->width(),
            $placement->height()
        );

        $usedPages[spl_object_id($currentPage)] = true;
        $currentTop = round($currentTop - $placement->height(), 4);
        $remainingHeight = round($remainingHeight - $placement->height(), 4);

        return [$currentPage, $currentRegion, $currentTop, $remainingHeight, $lastPage, $pagesCreated];
    }

    /**
     * @param array<int, true> $usedPages
     *
     * @return array{Page, FlowRegion, float, float, Page, int}
     */
    private function flowTableContentBlock(
        TableContentBlock $block,
        Page $currentPage,
        FlowRegion $currentRegion,
        float $currentTop,
        float $remainingHeight,
        FlowRegion $continuationRegion,
        PageSize $pageSize,
        Page $lastPage,
        int $pagesCreated,
        array &$usedPages
    ): array {
        while (
            $remainingHeight <= 0.0001
            || !$this->canRenderTableInRegion(
                $block,
                FlowRegion::of($currentRegion->x(), $currentTop, $currentRegion->width(), $remainingHeight),
                $pageSize
            )
        ) {
            if (!$this->canRenderTableInRegion($block, $continuationRegion, $pageSize)) {
                throw new ValidationException(
                    'The continuation content flow region cannot fit the current table block.'
                );
            }

            [$currentPage, $currentRegion, $currentTop, $remainingHeight] = $this->advanceContentFlowPage(
                $lastPage,
                $pageSize,
                $continuationRegion
            );
            $lastPage = $currentPage;
            ++$pagesCreated;
        }

        $result = $currentPage->drawTableFragment(
            $block->table(),
            $currentRegion->x(),
            $currentTop,
            $currentRegion->width(),
            $remainingHeight,
            $block->options()
        );

        if ($result->height() > 0.0) {
            $usedPages[spl_object_id($currentPage)] = true;
            $currentTop = round($currentTop - $result->height(), 4);
            $remainingHeight = round($remainingHeight - $result->height(), 4);
        }

        $continuation = $result->continuation();

        while ($continuation !== null) {
            if (!$this->canRenderTableContinuationInRegion($continuation, $continuationRegion, $pageSize)) {
                throw new ValidationException(
                    'The continuation content flow region cannot fit the current table block.'
                );
            }

            [$currentPage, $currentRegion, $currentTop, $remainingHeight] = $this->advanceContentFlowPage(
                $lastPage,
                $pageSize,
                $continuationRegion
            );
            $lastPage = $currentPage;
            ++$pagesCreated;

            $continuationResult = $currentPage->continueTableFragment(
                $continuation,
                $currentRegion->x(),
                $currentTop,
                $currentRegion->height()
            );

            if ($continuationResult->height() <= 0.0) {
                throw new ValidationException(
                    'The continuation content flow region cannot fit the current table block.'
                );
            }

            $usedPages[spl_object_id($currentPage)] = true;
            $currentTop = round($currentTop - $continuationResult->height(), 4);
            $remainingHeight = round($currentRegion->height() - $continuationResult->height(), 4);
            $continuation = $continuationResult->continuation();
        }

        return [$currentPage, $currentRegion, $currentTop, $remainingHeight, $lastPage, $pagesCreated];
    }

    /**
     * @return array{Page, FlowRegion, float, float}
     */
    private function advanceContentFlowPage(Page $anchorPage, PageSize $pageSize, FlowRegion $continuationRegion): array
    {
        $page = $this->insertPageAfter($anchorPage, $pageSize);

        return [$page, $continuationRegion, $continuationRegion->y(), $continuationRegion->height()];
    }

    private function canRenderTextBlockInRegion(TextContentBlock $block, FlowRegion $region, PageSize $pageSize): bool
    {
        $scratchPage = $this->createScratchPage($pageSize);
        $result = $scratchPage->drawTextBlockFragment(
            $block->text(),
            $region->x(),
            $this->textBaselineForTop($region->y(), $block->options()),
            $region->width(),
            $region->height(),
            $block->options()
        );

        return $result->lineCount() > 0 || $result->isComplete();
    }

    private function canRenderImageInRegion(ImageContentBlock $block, FlowRegion $region): bool
    {
        return $this->resolveImageBlockPlacement($block, $region)->height() <= ($region->height() + 0.0001);
    }

    private function canRenderTextContinuationInRegion(
        TextBlockContinuation $continuation,
        FlowRegion $region,
        PageSize $pageSize
    ): bool {
        $scratchPage = $this->createScratchPage($pageSize);
        $result = $scratchPage->continueTextBlockFragment(
            $continuation,
            $region->x(),
            $this->textBaselineForTop($region->y(), $continuation->options()),
            $region->height()
        );

        return $result->lineCount() > 0;
    }

    private function canRenderTableInRegion(TableContentBlock $block, FlowRegion $region, PageSize $pageSize): bool
    {
        try {
            $scratchPage = $this->createScratchPage($pageSize);
            $result = $scratchPage->drawTableFragment(
                $block->table(),
                $region->x(),
                $region->y(),
                $region->width(),
                $region->height(),
                $block->options()
            );

            return $result->height() > 0.0;
        } catch (ValidationException) {
            return false;
        }
    }

    private function canRenderTableContinuationInRegion(
        TableContinuation $continuation,
        FlowRegion $region,
        PageSize $pageSize
    ): bool {
        try {
            $scratchPage = $this->createScratchPage($pageSize);
            $result = $scratchPage->continueTableFragment(
                $continuation,
                $region->x(),
                $region->y(),
                $region->height()
            );

            return $result->height() > 0.0;
        } catch (ValidationException) {
            return false;
        }
    }

    private function textBaselineForTop(float $topY, ?TextBlockOptions $options): float
    {
        $options ??= new TextBlockOptions();
        $paddingTop = $options->padding()?->top() ?? 0.0;

        return round($topY - $options->fontSize() - $paddingTop, 4);
    }

    private function resolveImageBlockPlacement(ImageContentBlock $block, FlowRegion $region): ImageBlockPlacement
    {
        return (new ImageBlockSizer($this->imageAssets))->placementFor(
            $block->path(),
            $region,
            $block->options() ?? ImageBlockOptions::fitToRegionWidth()
        );
    }

    private function alignmentOffset(PageNumberRegion $region, float $labelWidth): float
    {
        return match ($region->alignment()) {
            TextAlignment::Left => 0.0,
            TextAlignment::Center => round(($region->width() - $labelWidth) / 2, 4),
            TextAlignment::Right => round($region->width() - $labelWidth, 4),
        };
    }

    private function formatPageNumberLabel(int $currentNumber, int $totalSelectedPages, PageNumberOptions $options): string
    {
        $label = $options->prefix() . $currentNumber;

        if ($options->currentOfTotalSeparator() !== null) {
            $label .= $options->currentOfTotalSeparator() . $totalSelectedPages;
        }

        return $label . $options->suffix();
    }

    private function assertPositiveFinite(float $value, string $name): void
    {
        if (!is_finite($value) || $value <= 0.0) {
            throw new ValidationException(sprintf('%s must be a positive finite number in PDF points.', $name));
        }
    }
}
