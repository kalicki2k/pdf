# Alpha Scope

This document describes the current release scope without roadmap promises.

## Supported Today

- PHP 8.3+
- Documents with one or more pages
- Explicit `PageSize` values with A4 as the default
- Explicit page insertion, same-document page duplication, same-library document import/append/extract, external PDF append, page reordering and safe single-page deletion through typed helpers
- Fixed-position text via `Page::drawText()`
- Embedded TrueType fonts via `Document::registerFont()`, with the characters a file shows as ranges of code points where a family brings a file per character set, and `TextOptions::withFont()`
- UTF-8 text input for embedded TrueType fonts via Unicode codepoint-to-glyph mapping, including code points beyond the BMP
- Ligatures, kerning and the other default substitutions and horizontal adjustments of a font, read from its `GSUB`, `GPOS` and legacy `kern` tables in plain PHP
- The script of a text taken from its characters, each script shaped with its own script of the font; the language of a text as a BCP 47 tag and the OpenType features it asks for through `TextOptions`, for fixed text and for measurement
- Normalisation of text the way a shaping engine does it: characters a font lacks by their parts, decomposed input as composed glyphs, syllables of Hangul from their jamo, and default-ignorable characters such as the soft hyphen without a glyph
- Ordered fallback fonts via `Document::registerFallbackFont()` and, for a text alone, `TextOptions::andFallbackFonts()`; every character, with the marks behind it as one piece, is taken from the first font of the chain that shows it
- Instances of a variable font: a file is registered with the value on each of its axes, by the tag, and stands at that location with its advances, metrics, outlines and layout, computed as the shaper and the rasterizer of a browser do; `Document::fontVariationAxes()` tells the axes of a font
- Underline, strikethrough and character spacing via `TextOptions` and `TextBlockOptions`
- Vertical font metrics via `Document::fontMetrics()`: the line metrics a font asks for by its `USE_TYPO_METRICS` flag, otherwise those of its `hhea` table, and all three sets it carries readable as `LineMetrics`
- Text width measurement via `Document::measureTextWidth()`
- The positions of the characters of a text via `Document::measureTextPositions()`, for consumers that lay a text out themselves
- Automatic `/ToUnicode` CMaps for the current supported Helvetica and embedded-TrueType text paths
- Automatic glyph-usage-based subsetting for embedded TrueType fonts
- Fixed-width wrapped text blocks via `Page::drawTextBlock()` with left, center and right alignment
- Height-bounded text-block fragments via `Page::drawTextBlockFragment()` and manual continuation via `Page::continueTextBlockFragment()`
- Document-level text flow via `Document::flowTextBlock()` with one start region and one repeated continuation region
- Static default page templates via `PageTemplate` and `Document::setDefaultPageTemplate()`
- Eager document-level page numbering via `Document::numberPages()`
- Clickable external URL links plus internal page, page-position and anchor links via `Page::addLink()`
- Reusable page-bound anchors via `Page::addAnchor()`
- Nested document outlines/bookmarks via `Document::addOutline()`
- Visible table-of-contents rendering from the current outline tree via `Document::drawOutlineTableOfContents()` and `continueOutlineTableOfContents()`, including optional dotted leaders for internal page-number rows
- Insert-aware visible table-of-contents page insertion before a chosen reference page via `Document::insertOutlineTableOfContentsBefore()`
- Structured table rendering via `Page::drawTable()` plus manual table fragments via `Page::drawTableFragment()` and `Page::continueTableFragment()`
- Document-level table flow via `Document::flowTable()` with one start region and one repeated continuation region
- Document-level mixed-content flow via `Document::flowContent()` with text blocks, images, tables and spacers
- RGB text color via `TextOptions` and `TextBlockOptions`
- Text-block padding, optional background and optional border
- Stroked lines and rectangles via `Page::drawLine()` and `Page::drawRect()`
- Rectangle fill with stroke-only, fill-only and stroke+fill paint modes
- Images via `Page::drawImage()` for:
  - JPEG: 8-bit grayscale, 8-bit RGB
  - PNG: every color type (grayscale, RGB, palette, grayscale+alpha, RGBA), bit depths 1/2/4/8/16, Adam7 interlacing and `tRNS` transparency; alpha is written as a PDF soft mask
- Basic PDF `/Info` metadata:
  - `Title`
  - `Author`
  - `Subject`
  - `Keywords`
- Domain-specific exceptions for invalid input, unsupported images, invalid document state and write failures

## Unsupported Today

- HTML or CSS rendering
- General automatic page-break management, arbitrary flowing across pages, justification, vertical alignment or rich-text spans
- Multi-region flow plans, headers/footers or a general document layout engine
- Dynamic page numbering, total-page placeholders, deferred templating or page-template variants
- Deferred page-number placeholders, `Page X of Y`, automatic renumbering or numbering variants
- Arbitrary annotation types, notes, attachments, JavaScript actions or a general interactive-PDF framework
- Table spans, images in cells, rich-text cells or general multi-region structured-content layout
- OpenType CFF, TTC, color emoji fonts, bidirectional text, script-specific shaping or the attachment of marks
- Variations of the vertical metrics of a variable font (`VVAR`), of its hinting program (`cvar`) or of `CFF2` outlines; its `STAT` table and its named instances
- Transparency, gradients, CMYK, ICC profiles, clipping, transforms or general path APIs
- JPEG CMYK and animated PNG; PNG color management chunks (`gAMA`, `iCCP`, `sRGB`) are ignored
- Arbitrary PDF editing, page-range import, merge, split or broad external PDF manipulation
- Bulk/range page deletion or selective cross-document page cloning/import
- Forms, signatures, encryption, PDF/A or PDF/UA
- XMP metadata, creator or producer fields, or timestamps

## Validation Boundaries

- Coordinates are accepted as raw PDF user-space coordinates in points.
- Negative coordinates are allowed.
- Non-finite coordinates are rejected.
- Width, height, stroke width, font size and page size dimensions must be positive finite numbers.
- RGB channels must be between 0 and 255.
- Built-in Helvetica covers WinAnsi; any other character is resolved through the fallback fonts.
- Embedded TrueType text accepts UTF-8 input only when the selected font or one of the fallback fonts has a glyph for a character or for the parts it is made of.
- Embedded TrueType fonts are subset automatically from the actual glyph usage of the current document; built-in Helvetica is unchanged.
- Text measurement shapes text the way rendering does and adds character spacing between characters only.
- Of a font's layout tables the language system of the script of the text is read for the language of the text; the lookups that attach marks and `curs` move nothing, as a line of a PDF leaves the marks to the glyph outlines, and a glyph a font classes as a mark keeps the advance of its width table.
- A text in several scripts is shaped script by script without kerning between two scripts; a script-specific shaping such as Indic or the joining forms of Arabic does not take place.
- Text blocks, tables, page numbers and TOC entries take the default forms of a font and the fallback fonts of the document; `andLanguage()`, `andOpenTypeFeatures()` and `andFallbackFonts()` act on fixed text and on measurement only.
- A lookup that names data beyond the font is ignored, and one the font states wrongly is dropped while its glyphs stay as they were.
- Default-ignorable characters show no glyph and are missing from text copied out of the PDF.
- Character spacing must be a finite number of PDF points.
- Generated `/ToUnicode` mappings use the same actual encoded font-code path as rendering. A character a font takes apart keeps its first glyph as long as nothing else claims it; otherwise its glyphs stand for the characters the font maps to them, so the text reads alike, such as Dž for ǅ.
- A character that neither the selected font nor any fallback font covers raises `UnsupportedTextException`; `Document::setUnsupportedTextBehavior(UnsupportedTextBehavior::Replace)` renders it as U+FFFD from the first fallback font that has it or drops it when none does.
- Empty text draws nothing and registers no font resource.
- Same-library import and append carry the fallback fonts of the source over so imported pages keep rendering.
- Text-block width and line height must be positive finite numbers.
- Text-block padding values must be non-negative finite numbers.
- Text blocks wrap on spaces, tabs and explicit newlines with deterministic token splitting for overlong words.
- A line of a text block is as wide as its part of the paragraph shaped in one piece, so the kerning between the words counts for the break; the advance widths and the kerning of a font are not rounded.
- Text-block box styling does not change the meaning of the content width.
- Text-block fragment height is interpreted as outer height, including padding when present.
- Document-level text flow reuses the fragment path and auto-created continuation pages reuse the start page size.
- Default page templates are applied eagerly only to pages created after the template is set.
- Page numbering is eager, applies only to pages that already exist and is not automatically updated later.
- Inserted pages are bound to the document immediately, default to the reference page size when no explicit size is provided and receive the current default page template.
- Duplicated pages are new same-document pages inserted immediately after the source page, copy the source page size plus existing page-local content and link regions and do not re-apply the current default page template.
- Page duplication does not auto-clone public anchor handles, document outlines or visible TOCs beyond whatever rendered page content already existed on the source page.
- Appended pages are new target-document pages created from another in-memory `kalle/pdf` document, import page-local content and links, remap internal page/page+y/anchor targets within the appended page set and do not import source document outlines.
- `Document::importDocument()` adds typed selective same-library import with `DocumentPageSelection::all()/between()/pages(...)` plus `DocumentImportPlacement::end()/before()/after(...)`.
- `Document::extractPages()` creates a fresh in-memory target document and reuses the same same-library selective-import rules for selected pages.
- Same-library selective import rejects repeated explicit source pages and rejects imported page-local internal links whose targets fall outside the selected import set.
- Extracted documents start without copied document-level metadata or copied default page templates in this milestone, and extraction fails clearly when the selection matches no source pages.
- `Document::appendPdf()` remains the convenience wrapper for importing every page from one existing PDF file path at the end of the current document.
- `Document::importPdf()` adds typed selective external-PDF import with `PdfPageSelection::all()/between()/pages(...)` plus `PdfImportPlacement::end()/before()/after(...)`.
- `Document::merge()` sequences typed same-library document sources and typed external PDF sources through the existing append/import helpers in caller order.
- External PDF import currently supports non-encrypted classic xref-table PDFs with a standard page tree, `/MediaBox` extraction and page visual preservation through isolated imported-page resources.
- External PDF import does not currently import source annotations, outlines, forms, JavaScript or named destinations.
- Imported external pages do not re-apply the current default page template and remain normal target pages for later drawing, reordering and deletion.
- Imported external PDFs fail clearly on invalid paths, malformed files, encrypted inputs and unsupported structures such as xref streams or incremental-update chains.
- `Document::merge()` is fail-fast, does not roll back earlier successful sources when a later source fails and still keeps same-library page-range selection outside the merge-source model in this milestone.
- Page reordering changes the current document order used for output and navigation resolution, but it does not auto-update already rendered page numbers or visible TOC page-number labels.
- Page deletion removes one page from the current document state and write-time snapshot; surviving pages keep identity and content unchanged.
- Removed pages stop belonging to the document for later structure APIs; deleting the last remaining page is allowed, but `output()` still rejects an empty document.
- Page deletion fails clearly if any surviving link or outline target would still reference the removed page or anchors on it.
- Detached pages are also rejected by later page-level navigation mutations that require live page targets, such as `Page::addLink()` and `Page::addAnchor()`.
- Link rectangles must use finite coordinates and positive finite sizes.
- Anchor positions must be finite PDF-point coordinates.
- Internal link targets, anchor targets and outline page targets must belong to the same document.
- Outlines are eager, may be nested and are resolved against the current page order during output.
- Internal page destinations currently support page-top and page+y targets only.
- Visible TOCs are eager page mutations that flatten the current outline tree into clickable rows with optional internal page numbers.
- Visible TOCs require explicit caller-provided pages and regions, support manual continuation and fail clearly when no entry fits in an empty region.
- Insert-aware visible TOCs dry-run the current outline tree plus assumed inserted TOC page counts until pagination stabilizes, then insert and render eagerly once.
- Selected-range numbering uses 1-based page positions and eager current-of-total totals refer to the selected page set.
- Table layout is eager and uses deterministic fixed, flex and mixed fixed+flex column widths plus wrapped text cells.
- Fixed column widths are allocated before flex columns; if fixed widths exhaust the available table width, rendering fails clearly instead of clamping widths.
- Table fragments keep whole rows atomic, repeat the optional single header row on continuation fragments and fail clearly when the next row cannot fit into an empty fragment region.
- Document-level table flow reuses the fragment path, auto-creates continuation pages with the start page size and fails clearly when the continuation region cannot fit the repeated header plus one body row.
- Mixed-content flow reuses the existing text fragment path, the existing table fragment path, the existing image drawing path and explicit spacer blocks while consuming blocks vertically from the current top edge.
- Mixed-content image blocks are atomic, reuse `Page::drawImage()`, preserve aspect ratio, default to fit-to-region-width and can apply an optional max render height plus horizontal alignment.
- Font files must exist, be readable and match the currently supported TrueType `.ttf` subset.
- A variation axis is named by its tag of four characters and takes a finite number; a value beyond the range of its axis stands at the end of the axis, an axis without a value at its default, an axis the font does not have raises `InvalidFontException`, and a value for a font that is not variable `UnsupportedFontException`. The same file at another location is another font.
- A variable font without an `HVAR` table takes its advances from the points that stand for them, rounded as the rasterizer does, where the shaper of a browser sums them in single precision; an advance can differ by one unit of the font there.
- A tuple of `gvar` that names no points moves every point, as the specification reads it, where FreeType leaves it out.
- The ascent, descent and line gap of a font are the set it asks for by the `USE_TYPO_METRICS` flag of its `OS/2` table, otherwise those of its `hhea` table, and where `hhea` names no ascent and no descent, the Windows ones of `OS/2`; a set that names neither does not count.
- Image files must exist, be readable and match the currently supported format subset.
- PNG images with interlaced rows, an alpha channel or `tRNS` transparency are decoded and need the `zlib` extension; other PNG images are handed to PDF unchanged.
- Decoded PNG rows are deflated as they are and as their difference to the row above, and the smaller stream is kept, so no image grows by the filter.
- Animated PNGs fail clearly with `UnsupportedImageException`, malformed PNG data fails clearly with `InvalidImageException`.

## Likely Future Directions

These are reasonable next areas, not release promises:

- richer path and graphics-state support
- broader image support
- script-specific shaping, the attachment of marks and bidirectional text
- richer paragraph layout and pagination
- additional metadata fields and later XMP
