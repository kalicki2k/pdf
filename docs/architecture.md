# Architecture

## Public API

The public API stays intentionally small:

- `Kalle\Pdf\Document`
- `Kalle\Pdf\Page`
- `Kalle\Pdf\Anchor`
- `Kalle\Pdf\PageSize`
- `Kalle\Pdf\PageTemplate`
- small value objects such as `Color`, `FontMetrics`, `LineMetrics`, `TextPositions`, `LineStyle`, `RectangleStyle`, `TextOptions`, `TextBlockOptions`, `FlowRegion`, `TextFlowPlan`, `TextBlockContinuation`, `TextBlockFragmentResult`, `TextFlowResult`, `PageSelection`, `PageNumberRegion`, `PageNumberOptions`, `PageNumberResult`, `LinkRect`, `LinkTarget`, `OutlineItem`, `TableOfContentsOptions`, `TableOfContentsContinuation`, `TableOfContentsResult`, `TableOfContentsPagePlan`, `TableOfContentsInsertionResult`, `Table`, `TableColumn`, `TableRow`, `TableCell`, `TableOptions`, `TableResult`, `TableContinuation`, `TableFragmentResult`, `TableFlowPlan`, `TableFlowResult`, `ContentSequence`, `ContentFlowPlan`, `ContentFlowResult`, `TextContentBlock`, `ImageContentBlock`, `ImageBlockOptions`, `TableContentBlock`, `SpacerBlock`, `DocumentAppendResult` and `PdfAppendResult`

`Document` manages page creation, page order and basic document metadata, `Page` owns page size and records content operations, and `PageSize` models width and height explicitly as a value object. PDF serialization stays entirely outside the public API classes.

All public coordinates and dimensions use PDF points directly. Negative coordinates stay intentionally allowed so legitimate content outside the visible page box is not blocked by the API.

## Internal Structure

The writer pipeline lives under `Kalle\Pdf\Internal\Writer`:

- `PdfWriter`
- `ObjectRegistry`
- `CrossReferenceTable`
- `ResourceRegistry`
- `PageResourcePlanner`
- `PageContentRenderer`
- `ContentStreamBuilder`

`Kalle\Pdf\Internal\Content` models page operations as typed internal data objects. The current set is `DrawTextOperation`, `DrawLineOperation`, `DrawRectOperation`, `DrawImageOperation` and `DrawImportedPdfPageOperation`.

Simple styling data now stays alongside those operations without pushing PDF syntax back into the public API:

- `DrawTextOperation` carries semantic text plus optional RGB text color
- `DrawLineOperation` carries geometry plus `LineStyle`
- `DrawRectOperation` carries geometry plus `RectangleStyle`

Before writing, the current document state is converted into a small immutable write-time snapshot under `Kalle\Pdf\Internal\Document`:

- `DocumentDefinition`
- `PageDefinition`
- `DocumentDefinitionBuilder`

This means `PdfWriter` no longer traverses mutable public `Document` and `Page` objects directly. The writer now works from a stable internal definition containing ordered pages, page sizes, operations, metadata and a frozen image-asset view for that render pass.

`Kalle\Pdf\Internal\Text` now holds the small semantic text layer used by the renderer:

- `TextRun`
- `FontReference`
- `TextEncoder`
- `EncodedText`
- `FontShaper`
- `ShapedGlyph`
- `UnicodeNormalization`
- `FontTextUsage`
- `WinAnsiEncoding`
- `ToUnicodeCMapBuilder`
- `FontMetrics`
- `FontMetricsResolver`
- `TextMeasurer`

`Kalle\Pdf\Internal\TextLayout` adds the first narrow layout layer:

- `TextBlockLayouter`
- `TextBlockLayout`
- `TextBlockLine`
- `TextBlockPaginator`
- `TextBlockFragment`

`Kalle\Pdf\Internal\TableLayout` adds a first structured-content layout layer:

- `TableLayouter`
- `ColumnWidthResolver`
- `TableLayout`
- `TableRowLayout`
- `TableCellLayout`
- `TablePaginator`
- `TableFragment`

Embedded font assets live separately under `Kalle\Pdf\Internal\Font`:

- `FontAssetStore` owns parsed TrueType assets for the document lifecycle
- `FontAssetCollection` is the immutable write-time snapshot used during rendering
- `FontAssetReference` is the lightweight handle used by semantic font references
- `TrueTypeFontReader` parses the current alpha TTF subset into a typed `TrueTypeFontAsset`
- `TrueTypeSubsetBuilder` derives writer-local subset font programs from the actual embedded-font glyph usage of the current document
- `OpenTypeReader` reads the tables, records and offsets of a font by the OpenType specification
- `OpenTypeLayoutTable` reads the script, feature and lookup lists that `GSUB` and `GPOS` share, matches contextual rules, and evaluates the feature variations of a table from version 1.1 on with their conditions at the location of the font; `CoverageTable` and `ClassDefinitionTable` read the two structures those rules are built on
- `OpenTypeLanguageSystem` is the language system a text gets its features through, the one `OpenTypeLayoutTable` selects for the tags of the script and the language of the text
- `OpenTypeTags` gives the script tags of a Unicode script and the language system tags of a BCP 47 language tag, from the table `OpenTypeLanguageTags`
- `GlyphSubstitution` applies the lookups of `GSUB`, `GlyphPositioning` those of `GPOS` that adjust a glyph horizontally, with the deltas the variation indexes of its value records name at the location, and `LegacyKernTable` the `kern` table of a font without `GPOS` kerning
- `GlyphClasses` reads the glyph classes of `GDEF`, which the lookup flags rely on
- `ShapingEnvironment` holds what a font carries for shaping and drops a table that cannot be read
- `GlyphRun` is the glyph sequence the lookups work on, with the characters every glyph stands for
- `FontUnits` converts font units to thousandths of the font size, exactly for the widths text is measured and drawn with and rounded for the values a PDF states as whole numbers
- `VariationAxes` reads the `fvar` and `avar` tables of a variable font and finds the place on the axes a value stands for: normalized to the range from −1 to 1 in single precision, limited to the axis and mapped through `avar`. `VariationLocation` is that place, for the shaper in 2.14 and for the rasterizer in 16.16, and `VariationAxisValues` what a registration names by tag
- `FontInstance` is a variable font at a location: its advances from `HVAR` or, without that table, from the four points every glyph carries behind its outline that stand for them, its metrics from `MVAR`, and the data of its glyphs with their `gvar` deltas applied. `TrueTypeGlyph` takes a glyph of `glyf` apart and puts it back together with moved points
- `ItemVariationStore` reads the stores of `HVAR`, `MVAR` and `GDEF` with their regions and delta sets, `DeltaSetIndexMap` maps a glyph to a delta set, and `EvaluatedVariationStore` is a store at a location: the share of every region is computed once for the shaper in single precision and once for the rasterizer in fixed point
- `GlyphVariations` reads `gvar`: the tuples of a glyph with the scalar of each at the location, their deltas summed in 16.16, and the points a tuple does not name interpolated as the `IUP` instruction of a font does
- `Fixed16` is the fixed-point arithmetic of the rasterizer, 16.16 with rounding half up, and `Float32` that of the shaper, every intermediate result rounded to single precision

Image metadata and format validation live under `Kalle\Pdf\Internal\Image`. That layer produces a shared internal `PdfImage` model while JPEG and PNG readers stay format-specific. `PngImageDecoder` handles the PNG variants that PDF cannot read from the PNG filter stream directly: interlaced rows and pixels carrying alpha. `RowDeflater` deflates the decoded rows twice, as they are and each as its difference to the row above, and keeps the smaller stream; only the second form carries filter types and needs the `DecodeParms` of the PNG predictor.

Document-owned image assets now also live under `Kalle\Pdf\Internal\Image`:

- `ImageAssetStore` owns parsed image payloads for the document lifecycle
- `ImageAssetReference` is the lightweight handle stored in image page operations

This means repeated image placement does not keep duplicating full image payloads on the page-operation side before writing.
The current reuse strategy is deterministic and pragmatic: repeated use of the same file path is resolved once per document, and identical image content across different paths collapses onto the same asset key after the first load of each distinct path.

The same ownership pattern now exists for embedded fonts: `Document::registerFont()` resolves a document-owned TTF asset once, under its path, the characters it shows and the values on its axes, so that the same file at another location of a variable font is another asset; `TextOptions` carries a small public font handle, and `FontReference` points either to a built-in base font or to an embedded font asset.

External PDF import now uses a similarly isolated ownership layer under `Kalle\Pdf\Internal\PdfImport`:

- `PdfFileImporter` parses the current narrow external-PDF subset
- `ImportedPdfPageAssetStore` owns imported external-page assets for the document lifecycle
- `ImportedPdfPageAssetCollection` is the immutable write-time snapshot used during writing
- imported page operations carry lightweight references rather than exposing editable foreign PDF objects publicly

Text measurement now sits beside rendering rather than inside it:

- `TextEncoder` is the validation and PDF-encoding boundary and splits a run into consecutive single-font segments
- built-in Helvetica stays on the existing WinAnsi byte path
- embedded TrueType fonts map UTF-8 code points to glyph ids, through `cmap` format 12 where a font provides it, and emit two-byte hex text strings for the PDF content stream
- a run is first encoded for its own font alone; only when a character needs another font is it resolved piece by piece against the chain of the fallback fonts of the text and of the document. Every font in turn takes the pieces it shows, a character with the marks behind it being one piece, as a browser shapes a text of a font family
- `Document::registerFallbackFont()` appends to the ordered fallback chain kept in `FontAssetStore`, and `TextOptions::andFallbackFonts()` gives a text its own fonts ahead of it; a character the selected font lacks is encoded for the first chain font that has it, so measurement, resource planning, subsetting, `/ToUnicode` and rendering share one segmentation
- `Document::registerFont()` takes the characters a file shows as `CharacterRanges`; the reader leaves the glyphs of the other characters out of the asset, so that a font takes no character outside its ranges neither as it is nor as its parts, and the asset key names the ranges
- `PageResourcePlanner` registers a font resource per segment, so a selected font whose characters all came from fallback fonts does not become a page resource
- `PdfWriter` collects embedded-font glyph usage first, builds deterministic writer-local subset assets, and then re-encodes text against those subset glyph ids for rendering and `/ToUnicode`
- `ToUnicodeCMapBuilder` derives PDF `/ToUnicode` CMaps from the actual encoded font-code usage collected during writing
- `FontMetricsResolver` resolves widths and vertical metrics for built-in or embedded fonts
- `TrueTypeFontReader` reads the three sets of line metrics of a font, those of `hhea` and the typographic and the Windows ones of `OS/2`, and gives the font the set its `USE_TYPO_METRICS` flag asks for, otherwise that of `hhea`, and where that names no line, the Windows ones; the internal `FontMetrics` carries all three beside them for `Document::fontMetrics()`
- `TextMeasurer` calculates widths in PDF points without touching page operations or PDF syntax generation; character spacing is added between characters only
- `PageContentRenderer` writes character spacing through `Tc` inside a saved graphics state and lowers underline and strikethrough onto filled rectangles derived from the metrics of the selected font
- `Document::fontMetrics()` exposes the resolved vertical metrics per em as a public value object

Shaping sits inside that boundary and works on the tables of a font alone:

- `UnicodeNormalization` holds the canonical decompositions, the compositions and the combining classes of one Unicode version, the ranges of the jamo and syllables of Hangul and of the default-ignorable characters; `tools/generate-unicode-normalization.php` writes the class from the files of the Unicode Character Database
- `UnicodeScript` holds the script of every character of the same Unicode version by its ISO 15924 code, which `tools/generate-unicode-script.php` writes from `Scripts.txt`; `resolve()` gives the script of every character of a text as a layout segments it, with characters that belong to no script of their own taking that of their neighbours
- `FontShaper::characters()` normalises the code points of a segment for its font: it forms the syllables of Hangul, shows a character by the parts it is made of when the font lacks it, orders marks by their combining class, composes a base with the marks behind it when the font has the composed character, and leaves default-ignorable characters out
- `FontShaper::shape()` splits the characters into runs of one script, and for each selects the language system of `GSUB` and of `GPOS` for the tags of the script and of the language, applies the lookups of the required feature and of the features that are on, `rvrn` first and the others after it, every lookup once and in the order of its index, substitutions before adjustments, and falls back to the `kern` table when no positioning feature kerns the run; it returns one `ShapedGlyph` per glyph with its advance, its horizontal shift and its kerning in thousandths of the font size, and the code points it stands for
- `TextRun` carries the language and the features a text asks for besides its text and its font, which `TextOptions` hands over for fixed text and for measurement
- a lookup that names data beyond the font is ignored for the rest of the document; one that reads wrongly is dropped and the glyphs are restored to what it left untouched
- a lookup is tried at the glyphs it starts with, those in the coverage of its subtables, which are read once per font; the place of a glyph in a coverage table and its class in a class definition are found once and kept, and a ligature set is read for the ligatures that go on with the glyph behind the ligand
- `TextEncoder` encodes a run once while the run object lives, as the writer asks for the same runs in its passes: planning the resources of every page, collecting the glyphs every font draws and the characters they stand for, and writing the content streams
- `EncodedText` carries the code units of one segment, which are glyph ids, with the code points each of them stands for and the kerning and shift after and before each of them: a ligature stands for several code points, a part that a decomposition added for none
- `TextMeasurer` sums the advances and the kerning, so a ligature takes the room of one glyph; there is no kerning between two fonts
- `ContentStreamBuilder` writes a segment without adjustments as `Tj` and one with adjustments as a `TJ` array, whose numbers move the pen between the glyph strings
- `FontTextUsage` is the usage of one font in the document: the code points each code unit stands for and every glyph that is drawn; `PdfWriter` collects it against the original fonts and translates it to the code units of the subset
- for `/ToUnicode`, `PdfWriter` gives every glyph the characters of its first use as a character of its own. A character that was taken apart keeps its first glyph as long as no other character claims that glyph and its other glyphs show nothing, so é is found as é. Otherwise its glyphs stand for the characters the font maps to them where each has one, which reads alike, such as e plus an acute accent for é or Dž for ǅ; this is repeated until nothing changes, because taking one character apart can claim a glyph of another
- `/W` lists every glyph that is drawn, including the parts of a character that no code point of the text names

Variable fonts run through the same paths with an instance in place of the font:

- `Document::registerFont()` and `Document::registerFallbackFont()` hand the values on the axes to `FontAssetStore`, which registers the file once per location; the reader cuts the instance, and a font without values stays its default instance with no instance at all
- the widths of an instance are worked out glyph by glyph from its advances: `TrueTypeFontAsset::widthForGlyphId()` gives them to the shaper, and `FontMetricsResolver` hands the text measurement a closure instead of the width table
- the layout tables are read at the location: the feature variations decide which features and lookups apply, and a device table of the variation index format adds the delta of its delta set to an adjustment, unrounded, as the shaper of a browser keeps it
- `TrueTypeSubsetBuilder` builds the embedded font program from the data of the instance, takes the advance and the left side bearing of the location into `hmtx`, and states the weight and the width of the location in `OS/2`, so the PDF holds a static font of that location

Wrapped text blocks sit one level above that:

- `TextBlockLayouter` consumes the shared measurement path and produces deterministic line definitions
- a paragraph is shaped once and `TextPositions` gives the width between any two offsets of it, so a line is as wide as its part of the paragraph with the kerning between its words; the public `Document::measureTextPositions()` hands the same positions to a consumer that lays a text out itself; every segment states with `EncodedText::textEnds()` where each of its code units ends in the text, which is what places the glyphs on those offsets
- wrapping is intentionally narrow: spaces, tabs and explicit newlines, plus deterministic character-based fallback splitting for overlong tokens on the offsets of the same shaping
- `Page::drawTextBlock()` uses that layout result and then records ordinary text operations rather than introducing a separate PDF text-block writer path
- optional text-block padding and box styling are computed at the page layer and lowered onto the existing rectangle operation path before the text operations are recorded
- content width stays semantically separate from outer box width, so layout and box styling do not compete for the same measurement input
- `TextBlockPaginator` slices a fully wrapped layout into deterministic height-bounded fragments without creating a second wrapping system
- public continuations carry the remaining wrapped lines plus the resolved block options so manual continuation on a later page can reuse the same semantics

Document-level text flow now sits one level above the fragment API:

- `Document::flowTextBlock()` orchestrates one start-page fragment plus repeated continuation fragments
- `FlowRegion` keeps the region contract typed: content width plus outer fragment height
- `TextFlowPlan` currently models one first region and one repeated continuation region
- `TextFlowResult` exposes the small public summary of a completed flow operation
- the helper inserts continuation pages after the last page used by the flow and reuses the start page size by default

Document-level table flow now mirrors that same structure without inventing a second table system:

- `Document::flowTable()` orchestrates one start-page table fragment plus repeated continuation fragments
- `TableFlowPlan` currently models one first region and one repeated continuation region
- `TableFlowResult` exposes the small public summary of a completed table-flow operation
- the helper reuses `Page::drawTableFragment()` and `Page::continueTableFragment()` instead of introducing a new table layout path
- continuation pages are inserted after the last page used by the flow and reuse the start page size by default

Document-level mixed-content flow now sits one level above text and table flow:

- `Document::flowContent()` orchestrates one ordered vertical sequence of blocks
- `ContentSequence` keeps the public model typed and narrow
- `TextContentBlock`, `ImageContentBlock`, `TableContentBlock` and `SpacerBlock` are the current supported block types
- `ContentFlowPlan` currently models one first region and one repeated continuation region
- the helper keeps one top-down cursor per page and delegates actual rendering to existing text fragments, atomic image placement and table fragments
- image blocks stay atomic and reuse the existing `Page::drawImage()` path after a small `Internal\ContentFlow\ImageBlockSizer` calculates deterministic fit-to-region-width placement
- minimum-viability checks use scratch pages bound to the same document asset context so failures happen before blank continuation pages are inserted

Static page templates sit beside normal page creation rather than inside the writer:

- `PageTemplate` is a small public interface with `apply(Page $page): void`
- `Document::setDefaultPageTemplate()` stores one current default template for future pages
- `Document::addPage()`, `insertPageBefore()`, `insertPageAfter()` and flow-created continuation pages all reuse the same bound page-creation path
- `duplicatePageAfter()` creates another bound page without re-applying the current default template, then copies the source page's current operations and page-local links as data
- `importDocument()` reuses the same same-library page-copy path as `appendDocument()`, applies typed source-page selection plus end/before/after placement and rejects imported page-local internal links whose targets fall outside the selected import set
- `appendDocument()` is now the all-pages-at-end convenience wrapper around `importDocument()`
- `extractPages()` creates a fresh empty target `Document` and delegates to `importDocument()` so page-copying, asset rebinding and link remapping stay on the same internal path
- `importPdf()` reuses that same classic non-encrypted external-PDF parser plus the same opaque imported-page asset model, then applies typed source-page selection and end/before/after placement onto normal bound target pages without template re-application
- `appendPdf()` is now only the all-pages-at-end convenience wrapper around `importPdf()`
- `merge()` is a small sequential orchestrator over `appendDocument()` and `importPdf()`, appending typed `MergeSource` entries in caller order and deliberately keeping fail-fast/no-rollback semantics instead of introducing a third assembly path
- `movePageBefore()` and `movePageAfter()` only mutate the explicit page-order list on `Document`; they do not recreate pages or page content
- `removePage()` mutates that same explicit page-membership/order list only after scanning surviving page links and outline targets for references to the page or anchors being removed
- surviving pages keep their identity and rendered content after deletion, while removed pages become detached from later document-structure operations
- `Page` now also carries a small live-membership handle so page-level navigation mutation can reject detached source pages and detached internal link targets before snapshot/output time
- templates draw through the same public `Page` methods as user code, so they do not create a hidden rendering path

Navigation now sits beside normal page and document mutation instead of inside the content-operation layer:

- `Page::addLink()` stores typed clickable regions independently from text or image rendering
- `Page::addAnchor()` creates reusable page-bound anchor handles with a vertical destination position
- `Document::addOutline()` stores a typed outline tree in insertion order
- `Document::drawOutlineTableOfContents()` and `continueOutlineTableOfContents()` flatten the current outline tree into eager visible TOC rows
- `Document::insertOutlineTableOfContentsBefore()` first dry-runs the current outline tree through the same visible-TOC paginator against assumed inserted-page counts, then inserts bound pages and renders the final TOC eagerly once the page count stabilizes
- `DocumentDefinitionBuilder` resolves public page and anchor targets into internal destination definitions before writing
- `PdfWriter` emits PDF link annotations on page objects and nested outline dictionaries on the catalog side
- internal destinations currently stay deliberately narrow and serialize to direct `/FitH` page destinations for page-top and page+y targets
- `Internal\Navigation\TableOfContentsLayouter` plus `TableOfContentsPaginator` reuse text measurement and wrapping for deterministic visible TOC rows, optional dotted leaders and insert-aware TOC dry runs
- page deletion safety is enforced before snapshot building by checking surviving page links and outline trees against the `Document` page-membership list; the writer still only sees already-valid surviving targets
- page duplication intentionally copies only page-local interactive data that already lives on `Page` itself; public anchor handles and document-level outline trees remain separate document structures
- same-library document import and extraction intentionally import only page-local interactive data; source outlines remain source-document state, while source page/page+y/anchor links are rewritten onto the imported target pages only when the target pages are also part of the selected import set
- external PDF append intentionally preserves only source page visuals; source annotations, outlines, forms and other interactive PDF structures are omitted in this first milestone
- navigation data is modeled separately from content streams, so the writer does not need fake drawing operations for interactivity

Document-level page numbering sits beside text flow and templates:

- `Document::numberPages()` iterates the current page order eagerly after document structure has been assembled
- `PageSelection` narrows numbering to an explicit 1-based subset of the current page order
- `PageNumberRegion` defines the baseline position, available alignment width and horizontal alignment
- `PageNumberOptions` keeps the current formatting scope narrow: starting number, optional prefix/suffix, optional eager current-of-total separator, font size, selection and existing `TextOptions`
- numbering reuses `Document::measureTextWidth()` plus `Page::drawText()` instead of introducing a placeholder or write-time numbering system
- because numbering is eager page content, later page reordering does not retroactively restamp already rendered labels

Tables sit at page level on top of the existing text and rectangle foundations:

- `Page::drawTable()` accepts a typed table model instead of nested arrays
- `ColumnWidthResolver` allocates explicit fixed widths first and then distributes remaining width deterministically across flex columns
- `TableLayouter` consumes those resolved widths and derives row heights from wrapped cell text
- `TablePaginator` slices an already laid-out table into deterministic height-bounded fragments without creating a second table layout system
- cells reuse `TextBlockOptions` for font, alignment, padding, color and box styling
- rendering stays eager on the current page and lowers to existing `drawRect()` and `drawText()` calls rather than introducing writer-level table primitives
- manual continuation carries a typed `TableContinuation` with the remaining laid-out rows and repeated-header context

The first graphics-state styling layer stays narrow and local:

- public `Color` values model RGB channels only
- line and rectangle style objects describe paint intent without exposing raw PDF operators
- `PageContentRenderer` maps those styles to local graphics-state changes such as `rg`, `RG`, `f` and `B`
- there is still no public canvas state API and no ExtGState abstraction yet

Document metadata lives separately under `Kalle\Pdf\Internal\Metadata`. The internal `DocumentMetadata` model keeps the currently supported info fields typed and leaves room for later additions such as `Creator`, `Producer`, timestamps or XMP.

Exception boundaries are kept deliberately small:

- `ValidationException` for clearly invalid numeric public API inputs
- `InvalidFontException` and `UnsupportedFontException` for font path, file and format problems
- `UnsupportedTextException` for text outside the current alpha encoding/font scope
- `InvalidDocumentException` for incomplete document state before serialization
- `InvalidImageException` and `UnsupportedImageException` for image path, file and format problems
- `InvalidPdfException` and `UnsupportedPdfException` for external PDF import path, structure and support-boundary failures
- `WriteFailure` for save operations that fail at the target path or filesystem layer

The current writer produces:

- PDF-Header
- indirect objects
- Catalog
- page tree
- page objects with per-page `MediaBox`
- content streams with text operators such as `BT`, `Tf`, `Td`, `Tj`, `TJ` and `ET`
- built-in Helvetica font objects on the classic simple-font path
- embedded TrueType composite font objects using `Type0` + `CIDFontType2` + `Identity-H`, with a `/W` array of every glyph that is drawn
- embedded TrueType font descriptor and subsetted `FontFile2` streams
- `/ToUnicode` CMap streams for built-in Helvetica and embedded TrueType fonts used in the document
- graphics operators such as `m`, `l`, `re`, `w` and `S` for stroked vector primitives
- basic device RGB color operators such as `rg` and `RG`
- rectangle fill operators `f` and `B`
- XObject image resources for JPEG and supported PNG files with `Do` calls in the content stream
- font resources for built-in Helvetica and document-registered embedded TrueType fonts
- image XObjects with deterministic reuse for identical image content
- imported-page Form XObjects plus cloned external page/resource objects for the current supported external-PDF subset
- PNG XObjects with `FlateDecode` and matching `DecodeParms` for PNG predictor data, plus indexed color spaces for palette PNGs and separate 8-bit soft-mask XObjects (`/SMask`) for PNG alpha; decoded rows whose difference to the row above made them smaller carry that filter type, the others are written as they are without `DecodeParms`
- optional `/Info` dictionary when document metadata is present
- cross-reference table
- trailer with `startxref` and `%%EOF`

Deterministic output matters here because the integration tests compare complete PDF bytes or stable structural markers.

The current internal split is deliberately incremental:

- page operations store semantic data only
- `DocumentDefinitionBuilder` freezes public document state into internal write-time definitions
- `PageResourcePlanner` scans operations and builds per-page resource usage
- `PageContentRenderer` turns operations into content stream commands
- external PDF pages are rendered through isolated imported-page Form XObjects, so foreign resource namespaces stay separate from generated document font/image resources
- `TextEncoder` owns the PDF text-string encoding step instead of the operation objects
- `WinAnsiEncoding` defines the current alpha text encoding boundary explicitly
- embedded TrueType text is normalised and shaped for its font by `FontShaper`; fallback fonts are resolved piece by piece, a character with the marks behind it being one piece, against the normalised characters
- `ToUnicodeCMapBuilder` reuses the actual encoded font-code usage so rendering, measurement and extraction fidelity do not drift apart
- `TextMeasurer` uses the same encoding boundary plus resolved font metrics for width calculation
- `TextBlockLayouter` owns the current line-breaking and horizontal alignment policy independently from PDF syntax emission
- `TextBlockPaginator` owns the current fragment slicing policy independently from PDF syntax emission
- `Document::flowTextBlock()` reuses the existing page-level fragment API instead of introducing a parallel document-layout engine
- default page templates are applied eagerly at page creation time and stay outside writer internals
- `Document::numberPages()` stamps existing pages eagerly and stays outside writer internals
- `Page::drawTable()` reuses the text measurement and text rendering foundations instead of adding a parallel text system
- `Page::drawTableFragment()` and `Page::continueTableFragment()` reuse the same table layout plus a small pagination layer instead of a second table rendering path
- `Document::flowTable()` reuses the same page-level table fragment path instead of introducing a document-level table engine
- `Document::flowContent()` reuses the existing text-block, image and table paths instead of introducing a mixed-content layout engine
- `Padding` and `RectangleStyle` keep the current text-block box model additive to the existing layout result instead of introducing a second container system
- line and rectangle style objects keep the current color/fill choices separate from geometry and separate from PDF operator emission
- `FontAssetStore` owns parsed embedded font payloads during document assembly, while `FontAssetCollection` provides the immutable snapshot used during writing
- embedded TrueType subsetting happens inside the writer from actual glyph usage, so public document/layout objects keep seeing the full parsed font asset while the PDF output only embeds the needed glyph program
- `ImageAssetStore` owns parsed image payloads during document assembly, while `ImageAssetCollection` provides the immutable snapshot used during writing and page operations only keep references

That keeps the alpha code small while removing the direct coupling between public document objects, text measurement and the PDF serialization pass.

## Current Tradeoffs

The current alpha is intentionally limited to fixed-position text, a narrow fixed-width text-block path, a narrow embedded TrueType path, RGB-only text and shape styling, stroked lines and rectangles, JPEG and PNG images and a small set of explicit metadata fields. That keeps the surface area small while still establishing typed page content, resource registration and a writer pipeline that can grow later.

## Likely Next Areas

- more path and graphics-state operations
- broader image support, including transparency-aware design work later
- script-specific shaping, the attachment of marks and bidirectional text
- other font kinds such as OpenType CFF and collections
- additional metadata fields and later XMP support
- more precise public exceptions only when the API surface genuinely needs them
