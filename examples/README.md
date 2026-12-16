# Examples

## `hello_world.php`

This example exercises the current public API:

- document metadata
- default and custom page sizes
- text drawing
- RGB text and vector styling
- stroked and filled rectangles
- JPEG and PNG image placement

Run it from a local checkout after installing dependencies:

```bash
composer install
php examples/hello_world.php
php examples/color_and_fill.php
php examples/embedded_font.php
php examples/variable_font.php
php examples/text_block.php
php examples/text_block_fragments.php
php examples/text_flow.php
php examples/page_template.php
php examples/page_numbers.php
php examples/table.php
php examples/table_fragments.php
php examples/table_flow.php
php examples/content_flow.php
php examples/navigation.php
php examples/outline_toc.php
php examples/outline_toc_insert.php
php examples/page_ordering.php
php examples/page_deletion.php
php examples/page_duplication.php
php examples/document_append.php
php examples/pdf_append.php
```

The script writes `examples/hello_world.pdf`.

## `embedded_font.php`

This example shows the additive embedded-font path:

- `Document::registerFont(...)`
- `Document::measureTextWidth(...)`
- `TextOptions::withFont(...)`
- mixed built-in Helvetica and embedded TrueType text in one document

It uses the repository test fixture `tests/Fixtures/fonts/NotoMono-Regular.ttf`, which is included under the SIL Open Font License 1.1.

## `variable_font.php`

This example shows instances of a variable font:

- `Document::registerFont(...)` with the values on the axes of the font, once per location
- `Document::fontVariationAxes(...)`
- `Document::measureTextWidth(...)` at each location
- the same text drawn at three weights of one file, each an embedded font program of its own

It uses the repository test fixture `tests/Fixtures/fonts/NotoSans-Variable-Subset.ttf`, which is included under the SIL Open Font License 1.1.

## `color_and_fill.php`

This example shows the first graphics-state styling layer:

- `Color::rgb(...)`
- `TextOptions::withColor(...)`
- `LineStyle::withColor(...)`
- `RectangleStyle::fill(...)`
- `RectangleStyle::strokeAndFill(...)`

It writes `examples/color_and_fill.pdf`.

## `text_block.php`

This example shows the current text-block API:

- `Page::drawTextBlock(...)`
- `TextBlockOptions`
- `Padding`
- `RectangleStyle`
- `TextAlignment`
- `TextBlockResult`

It renders fixed-width wrapped blocks with left, center and right alignment plus padded background/border boxes and writes `examples/text_block.pdf`.

## `text_block_fragments.php`

This example shows the first pagination primitive for text blocks:

- `Page::drawTextBlockFragment(...)`
- `Page::continueTextBlockFragment(...)`
- `TextBlockFragmentResult`
- `TextBlockContinuation`

It renders a bounded fragment on the first page, continues it manually on the second page and writes `examples/text_block_fragments.pdf`.

## `text_flow.php`

This example shows the document-level auto-flow helper:

- `Document::flowTextBlock(...)`
- `FlowRegion`
- `TextFlowPlan`
- `TextFlowResult`

It renders one wrapped text block across auto-created continuation pages and writes `examples/text_flow.pdf`.

## `page_template.php`

This example shows the narrow page-template primitive:

- `PageTemplate`
- `Document::setDefaultPageTemplate(...)`
- repeated static page decoration on manually added and auto-flow-created pages

It writes `examples/page_template.pdf`.

## `page_numbers.php`

This example shows the eager document-level page numbering helper:

- `PageSelection`
- `PageNumberRegion`
- `PageNumberOptions`
- `PageNumberResult`
- `Document::numberPages(...)`

It assembles a document first, then stamps page numbers onto a selected existing page range and writes `examples/page_numbers.pdf`.

## `table.php`

This example shows the first structured table API:

- `Table`
- `TableColumn`
- `TableRow`
- `TableCell`
- `TableOptions`
- `TableResult`
- `Page::drawTable(...)`

It renders a single-page table with a styled header row and wrapped body cells and writes `examples/table.pdf`.
The example uses a mixed column model with one flexible description column plus fixed quantity and price columns.

## `table_fragments.php`

This example shows the first manual table-pagination primitive:

- `Page::drawTableFragment(...)`
- `Page::continueTableFragment(...)`
- `TableContinuation`
- `TableFragmentResult`

It renders as many whole rows as fit on the first page, repeats the header on the continuation page and writes `examples/table_fragments.pdf`.
The example keeps the same mixed fixed+flex column widths across both fragments.

## `table_flow.php`

This example shows the document-level table auto-flow helper:

- `Document::flowTable(...)`
- `TableFlowPlan`
- `TableFlowResult`
- `FlowRegion`

It renders one table across auto-created continuation pages while reusing the existing table-fragment path and writes `examples/table_flow.pdf`.
The example uses one flexible description column plus fixed numeric columns so widths stay stable across pages.

## `content_flow.php`

This example shows the narrow mixed-content flow helper:

- `Document::flowContent(...)`
- `ContentSequence`
- `TextContentBlock`
- `ImageContentBlock`
- `ImageBlockOptions`
- `TableContentBlock`
- `SpacerBlock`
- `ContentFlowPlan`
- `ContentFlowResult`

It renders an introduction text block, a centered image block, a table and closing text as one vertical sequence across auto-created continuation pages and writes `examples/content_flow.pdf`.

## `navigation.php`

This example shows the first document-navigation layer:

- `Page::addLink(...)`
- `Page::addAnchor(...)`
- `LinkRect`
- `LinkTarget`
- `Document::addOutline(...)`
- `OutlineItem`

It writes clickable URL, page-top, page-position and anchor links plus nested document outlines and saves `examples/navigation.pdf`.

## `outline_toc.php`

This example shows the visible outline table-of-contents helper:

- `Document::drawOutlineTableOfContents(...)`
- `Document::continueOutlineTableOfContents(...)`
- `TableOfContentsOptions`
- `TableOfContentsResult`
- `TableOfContentsContinuation`

It renders the current outline tree as clickable TOC rows with optional dotted leaders across two explicit pages and writes `examples/outline_toc.pdf`.

## `outline_toc_insert.php`

This example shows the insert-aware visible TOC helper:

- `Document::insertOutlineTableOfContentsBefore(...)`
- `TableOfContentsPagePlan`
- `TableOfContentsInsertionResult`

It determines the required TOC page count first, inserts those TOC pages before the first content page and writes `examples/outline_toc_insert.pdf`.

## `page_ordering.php`

This example shows the current page insertion/reordering helpers in a practical TOC workflow:

- `Document::movePageBefore(...)`
- `Document::drawOutlineTableOfContents(...)`
- eager page numbering and visible TOC rendering staying unchanged after later reordering

It generates content first, renders TOC pages later, moves those TOC pages to the front and writes `examples/page_ordering.pdf`.

## `page_deletion.php`

This example shows the current page-deletion helper in a practical outline/TOC workflow:

- `Document::removePage(...)`
- `Document::insertOutlineTableOfContentsBefore(...)`
- eager visible TOC content staying unchanged after deleting an unreferenced page

It builds content plus a visible TOC, deletes an unreferenced appendix page and writes `examples/page_deletion.pdf`.

## `page_duplication.php`

This example shows the current same-document page duplication helper:

- `Document::duplicatePageAfter(...)`
- copied page-local link regions keeping their original targets
- duplicated pages remaining normal pages for later mutation

It duplicates a content page with an image and internal link, adds one extra note to the duplicate and writes `examples/page_duplication.pdf`.

## `document_append.php`

This example shows the same-library in-memory document append helper:

- `Document::appendDocument(...)`
- imported page-local links being remapped within the appended page set
- source document outlines staying source-document state

It appends one assembled `kalle/pdf` document to another and writes `examples/document_append.pdf`.

## `document_import.php`

This example shows the selective same-library document import helper:

- `Document::importDocument(...)`
- `DocumentPageSelection::between(...)`
- `DocumentImportPlacement::before(...)`
- `DocumentAppendResult`

It imports a selected range from one in-memory `kalle/pdf` document into another and writes `examples/document_import.pdf`.

## `document_extract.php`

This example shows the first same-library extraction helper:

- `Document::extractPages(...)`
- `DocumentPageSelection::between(...)`

It extracts a selected range into a fresh in-memory document and writes `examples/document_extract.pdf`.

## `pdf_append.php`

This example shows the first external PDF import helper:

- `Document::appendPdf(...)`
- `Document::importPdf(...)`
- `PdfPageSelection::between(...)`
- `PdfImportPlacement::before(...)`
- `PdfAppendResult`
- imported pages becoming normal target pages for later stamping and reordering

It generates a small source PDF on disk first, selectively imports part of that file into a second document and writes `examples/pdf_append.pdf`.

## `merge.php`

This example shows the first multi-source merge helper:

- `Document::merge(...)`
- `MergeSource::document(...)`
- `MergeSource::pdf(...)`
- `MergeResult`

It merges one in-memory appendix document and one selected external PDF page range into a target document and writes `examples/merge.pdf`.
