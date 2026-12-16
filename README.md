# kalle/pdf

`kalle/pdf` is an alpha PDF generation library for PHP 8.3+.

The current goal is narrow on purpose: generate valid, deterministic PDFs from a small public API without dragging public consumers through legacy-style abstractions or an HTML rendering layer.

## Alpha Status

This is an early alpha.

Supported today:

- documents with one or more pages
- explicit `PageSize` values with A4 as the default
- page insertion, same-document page duplication, same-library document import/append/extract, external PDF append, reordering and safe single-page deletion through typed helpers
- insert-aware visible TOC page generation before a chosen reference page
- fixed-position text with built-in Helvetica
- embedded TrueType fonts registered through `Document::registerFont(...)`, with the characters a file shows as ranges of code points where a family brings a file per character set, and an instance of a variable font by the values on its axes
- UTF-8 text input for embedded TrueType fonts through Unicode codepoint-to-glyph mapping (`cmap` format 4 and 12)
- the layout that a font carries for its text, read from the font alone in plain PHP: ligatures, kerning and the other default substitutions and horizontal adjustments, for fixed text, text blocks, tables and measurement alike
- normalisation of text the way a shaping engine does it: a character a font lacks is shown by the parts it is made of, decomposed input shows the glyphs of the composed characters, and syllables of Hangul are formed from their jamo
- default-ignorable characters such as the soft hyphen, zero-width spaces and joiners show no glyph
- ordered fallback fonts registered through `Document::registerFallbackFont(...)` and, for a text alone, through `TextOptions::andFallbackFonts(...)`; as a browser shapes a text of a font family, every character with the marks behind it is taken from the first font of the chain that shows it
- text width measurement including fallback fonts and character spacing, and the positions of the characters of a text for a consumer that lays it out itself
- underline, strikethrough and character spacing through `TextOptions` and `TextBlockOptions`, and the language of the text and its OpenType features through `TextOptions`
- vertical font metrics (ascent, descent, line gap and more) through `Document::fontMetrics(...)`, with the line metrics a layout engine gives a font and all three sets a font carries readable
- automatic `/ToUnicode` CMaps for the current supported text scope
- automatic glyph-usage-based subsetting for embedded TrueType fonts
- fixed-width text blocks with deterministic wrapping and left, center or right alignment
- height-bounded text-block fragments with typed continuation objects for manual multi-page flow
- document-level auto-flow for one text block across auto-created continuation pages
- document-level mixed-content flow for ordered sequences of text blocks, images, tables and spacers
- static default page templates applied to newly created pages
- eager document-level page numbering across existing pages
- clickable external links plus internal page and anchor links via page-level link regions
- nested document outlines/bookmarks to pages, page positions, anchors and URLs
- visible table-of-contents rendering from the current outline tree into explicit pages/regions
- insert-aware visible table-of-contents rendering before an existing reference page
- structured table rendering, including manual fragments and document-level auto-flow for one table
- RGB text color
- RGB stroke color for lines and rectangles
- rectangle fill with stroke-only, fill-only and stroke+fill modes
- JPEG images
- PNG images with all color types, bit depths and interlacing, including alpha and palette transparency (animation excluded)
- basic PDF `/Info` metadata
- deterministic output where reasonable for tests

Explicitly out of scope today:

- HTML or CSS rendering
- general automatic page-break management beyond the current narrow block-flow helpers, justification or vertical alignment
- rich text spans, paragraph styles or a general layout engine
- script-specific shaping (Indic, South East Asian, Arabic), bidirectional text, the attachment of marks by a font's positioning tables or color emoji fonts
- transparency for drawing operations (PNG alpha is supported through soft masks), gradients, CMYK, ICC profiles, clipping, transforms or a general path API
- arbitrary PDF editing, selective page-range import, merge/split suites or broad external PDF manipulation
- bulk or range page deletion or selective cross-document page import
- forms, signatures, encryption, PDF/A or PDF/UA
- XMP metadata, creator or producer fields, or timestamps

## Installation

Requires PHP 8.3+ with the `mbstring` and `zlib` extensions.

For local development or evaluation from a checkout:

```bash
composer install
```

For package consumers once an alpha tag is published:

```bash
composer require kalle/pdf
```

## Minimal Usage

```php
<?php

declare(strict_types=1);

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\Padding;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextOptions;

$document = new Document();
$document
    ->setTitle('Hello World Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Alpha API example')
    ->setKeywords('pdf,alpha,example');

$embeddedFont = $document->registerFont('/path/to/YourFont.ttf');
$document->registerFallbackFont('/path/to/NotoSans-Regular.ttf');
$embeddedWidth = $document->measureTextWidth('Łódź / Žluť', 12.0, TextOptions::withFont($embeddedFont));

$firstPage = $document->addPage();
// "Виктор" comes from the fallback font; the underline spans both fonts.
$firstPage->drawText('Kunde Виктор', 50, 820, 12, TextOptions::withUnderline()->andStrikethrough());
$firstPage->drawText('Buchstabenabstand', 50, 800, 12, TextOptions::withCharacterSpacing(0.2));
$firstPage->drawText('Hello World', 50, 780, 12, TextOptions::withColor(Color::rgb(220, 20, 60)));
$firstPage->drawText(
    'Łódź / Žluť',
    50,
    760,
    12,
    TextOptions::withFont($embeddedFont)->andColor(Color::rgb(0, 90, 200))
);
$firstPage->drawTextBlock(
    'A wrapped text block rendered inside a fixed width.',
    50,
    740,
    180,
    new TextBlockOptions(
        alignment: TextAlignment::Center,
        color: Color::rgb(0, 120, 0),
        padding: Padding::uniform(10.0),
        boxStyle: RectangleStyle::fill(Color::rgb(235, 245, 255))
    )
);
$firstPage->drawLine(50, 770, 180, 770, 1.5, LineStyle::withColor(Color::rgb(0, 128, 255)));
$firstPage->drawRect(50, 700, 120, 40, 2.0, RectangleStyle::strokeAndFill(
    Color::rgb(255, 250, 200),
    Color::rgb(220, 20, 60)
));
$firstPage->drawImage(__DIR__ . '/assets/sample.jpg', 50, 600, 120, 60);

$secondPage = $document->addPage(new PageSize(300.0, 500.0));
$secondPage->drawText('Custom page size', 40, 460, 14);
$secondPage->drawImage(__DIR__ . '/assets/sample.png', 40, 320, 160, 80);

$bytes = $document->output();
$document->save(__DIR__ . '/hello_world.pdf');
```

Coordinates and sizes use PDF points. Negative `x` and `y` coordinates are allowed because drawing outside the visible page area can be a valid PDF operation.

## Public API Snapshot

- `Document::addPage(?PageSize $size = null): Page`
- `Document::insertPageBefore(Page $referencePage, ?PageSize $size = null): Page`
- `Document::insertPageAfter(Page $referencePage, ?PageSize $size = null): Page`
- `Document::duplicatePageAfter(Page $sourcePage): Page`
- `Document::appendDocument(Document $source): DocumentAppendResult`
- `Document::importDocument(Document $source, DocumentPageSelection $selection, ?DocumentImportPlacement $placement = null): DocumentAppendResult`
- `Document::extractPages(DocumentPageSelection $selection): Document`
- `Document::appendPdf(string $path): PdfAppendResult`
- `Document::importPdf(string $path, PdfPageSelection $selection, ?PdfImportPlacement $placement = null): PdfAppendResult`
- `Document::merge(MergeSource ...$sources): MergeResult`
- `Document::movePageBefore(Page $page, Page $referencePage): self`
- `Document::movePageAfter(Page $page, Page $referencePage): self`
- `Document::removePage(Page $page): self`
- `Document::insertOutlineTableOfContentsBefore(Page $referencePage, TableOfContentsPagePlan $plan, ?TableOfContentsOptions $options = null): TableOfContentsInsertionResult`
- `Document::registerFont(string $path, ?array $characterRanges = null, array $axisValues = []): Font`
- `Document::registerFallbackFont(string $path, ?array $characterRanges = null, array $axisValues = []): Font`
- `Document::fontVariationAxes(Font $font): array` tells the axes of a variable font by their tag, each with its smallest, default and largest value and whether the font hides it
- `Document::setUnsupportedTextBehavior(UnsupportedTextBehavior $behavior): self`
- `Document::fontMetrics(?Font $font = null): FontMetrics`
- `Document::measureTextWidth(string $text, float $fontSize, ?TextOptions $options = null): float
- `Document::measureTextPositions(string $text, float $fontSize, ?TextOptions $options = null): TextPositions`
- `TextPositions::offsets(): list<int>`
- `TextPositions::widthAt(int $offset): float`
- `TextPositions::widthBetween(int $from, int $to): float`
- `Document::flowTextBlock(string $text, Page $startPage, TextFlowPlan $plan, ?TextBlockOptions $options = null): TextFlowResult`
- `Document::flowTable(Table $table, Page $startPage, TableFlowPlan $plan, ?TableOptions $options = null): TableFlowResult`
- `Document::flowContent(ContentSequence $content, Page $startPage, ContentFlowPlan $plan): ContentFlowResult`
- `Document::setDefaultPageTemplate(PageTemplate $template): self`
- `Document::numberPages(PageNumberRegion $region, ?PageNumberOptions $options = null): PageNumberResult`
- `Document::addOutline(OutlineItem ...$items): self`
- `Document::output(): string`
- `Document::save(string $path): void`
- `Document::setTitle(string $title): self`
- `Document::setAuthor(string $author): self`
- `Document::setSubject(string $subject): self`
- `Document::setKeywords(string $keywords): self`
- `Page::drawText(string $text, float $x, float $y, float $fontSize = 12.0, ?TextOptions $options = null): self`
- `Page::drawTextBlock(string $text, float $x, float $y, float $width, ?TextBlockOptions $options = null): TextBlockResult`
- `Page::drawTextBlockFragment(string $text, float $x, float $y, float $width, float $maxHeight, ?TextBlockOptions $options = null): TextBlockFragmentResult`
- `Page::continueTextBlockFragment(TextBlockContinuation $continuation, float $x, float $y, float $maxHeight): TextBlockFragmentResult`
- `Page::drawTable(Table $table, float $x, float $y, float $width, ?TableOptions $options = null): TableResult`
- `Page::drawTableFragment(Table $table, float $x, float $y, float $width, float $maxHeight, ?TableOptions $options = null): TableFragmentResult`
- `Page::continueTableFragment(TableContinuation $continuation, float $x, float $y, float $maxHeight): TableFragmentResult`
- `Page::drawLine(float $x1, float $y1, float $x2, float $y2, float $strokeWidth = 1.0, ?LineStyle $style = null): self`
- `Page::drawRect(float $x, float $y, float $width, float $height, float $strokeWidth = 1.0, ?RectangleStyle $style = null): self`
- `Page::drawImage(string $path, float $x, float $y, float $width, float $height): self`
- `Page::addLink(LinkRect $rect, LinkTarget $target): self`

## External PDF Import Scope

## Same-Library Document Import Scope

Supported today:

- `Document::appendDocument(Document $source): DocumentAppendResult`
- `Document::importDocument(Document $source, DocumentPageSelection $selection, ?DocumentImportPlacement $placement = null): DocumentAppendResult`
- `Document::extractPages(DocumentPageSelection $selection): Document`
- `DocumentPageSelection::all()`, `DocumentPageSelection::between(...)` and `DocumentPageSelection::pages(...)` with explicit 1-based source-page numbers
- `DocumentImportPlacement::end()`, `DocumentImportPlacement::before(...)` and `DocumentImportPlacement::after(...)`
- full-document append via `appendDocument(...)` or selective page import via `importDocument(...)`
- extraction into a fresh in-memory `Document` via `extractPages(...)`
- same-library imported pages preserving page size, content operations and page-local links
- target-document asset rebinding for embedded fonts and images
- imported pages remaining normal target pages for later drawing, reordering and deletion

Important semantics:

- source documents remain unchanged
- internal page/page+y/anchor link targets are remapped only when their targets are also part of the selected import set
- URL links are preserved unchanged
- imports fail clearly when an imported page-local internal link would target a source page or anchor outside the selected set
- `extractPages(...)` creates a fresh document with empty document-level metadata and without copying the source default page template
- source document-level outlines are not imported in this milestone

Current limitations:

- no self-import
- no empty extracted document when the selection matches no pages; that case fails clearly
- no source outline import
- no repeated source pages in one explicit selection
- no automatic TOC or page-number regeneration after import

## External PDF Import Scope

Supported today:

- `Document::appendPdf(string $path): PdfAppendResult`
- `Document::importPdf(string $path, PdfPageSelection $selection, ?PdfImportPlacement $placement = null): PdfAppendResult`
- `PdfPageSelection::all()`, `PdfPageSelection::between(...)` and `PdfPageSelection::pages(...)` with explicit 1-based source-page numbers
- `PdfImportPlacement::end()`, `PdfImportPlacement::before(...)` and `PdfImportPlacement::after(...)`
- appending all pages by default, or importing selected pages in the requested order
- importing selected pages at the document end by default or before/after a live target page
- non-encrypted classic xref-table PDFs with a standard page tree
- page size preservation from the source `/MediaBox`
- source page visuals preserved as opaque imported-page layers
- imported pages remaining normal target pages for later drawing, reordering and deletion
- repeated pages in an explicit page list are imported deterministically each time they are requested

Current limitations:

- file-path input only
- no encrypted PDFs
- no xref-stream/object-stream support
- no import of source annotations, outlines, forms, JavaScript or named destinations
- no low-level editing of imported source objects through the public API

## Merge Helper Scope

Supported today:

- `Document::merge(MergeSource ...$sources): MergeResult`
- `MergeSource::document(Document $source)` for full same-library document append
- `MergeSource::pdf(string $path, ?PdfPageSelection $selection = null)` for external PDF append/import
- appending multiple sources in the exact caller-provided order
- reusing the existing `appendDocument(...)` and `importPdf(...)` paths internally
- merged pages remaining normal target pages for later drawing, reordering and deletion

Important semantics:

- merge is intentionally a thin orchestrator over the existing source-specific append/import helpers
- same-library source documents remain unchanged
- external PDF imports keep the current opaque imported-page model and current unsupported scope
- merge is fail-fast and does not roll back sources already appended before a later source fails
- eager visible content such as already rendered TOCs or page numbers is not regenerated automatically after merge

Current limitations:

- no same-library page-range merge source yet; selective same-library import stays separate via `importDocument(...)`
- no remote/URL PDF input
- no full merge/split suite
- no automatic TOC or page-number regeneration

## Font Support Matrix

| Font path | Supported today | Unsupported today |
| --- | --- | --- |
| Built-in | Helvetica via default `drawText(...)`, WinAnsi input scope, characters outside it through fallback fonts | additional built-in base fonts |
| Embedded | TrueType `.ttf`, deterministic resource reuse, automatic glyph-usage-based subsetting, UTF-8 input through Unicode codepoint-to-glyph mapping (`cmap` format 4 and 12), ligatures, kerning and the font's other default layout, instances of a variable font by the values on its axes | OpenType CFF, TTC, color emoji fonts, bidirectional text, script-specific shaping, mark attachment, the variations of vertical metrics |

Current embedded-font text scope:

- built-in Helvetica covers WinAnsi; any other character is taken from the fallback fonts
- embedded TrueType fonts accept UTF-8 input when the font or a fallback font has a glyph for a character or for the parts it is made of
- `Document::registerFont(string $path, ?array $characterRanges = null, array $axisValues = [])` registers a file, with the characters it shows as `[from, to]` pairs of code points where they are given, as the `unicode-range` of a CSS `@font-face` rule limits a file. The font takes no character outside them, neither as it is nor as its parts, and the same file under other ranges is another font
- `Document::registerFallbackFont(string $path, ?array $characterRanges = null, array $axisValues = [])` appends a font to the document's ordered fallback chain; every uncovered character is taken from the first chain font that has it, for rendering, measurement, `/ToUnicode` and subsetting alike
- `TextOptions::andFallbackFonts([...])` gives a text its own fallback fonts, which come before those of the document. As a browser shapes a text of a font family, the chain is gone through in order and every font takes the characters that it shows of those still open, a character with the marks behind it as one piece; a character that a font lacks it shows as its parts where it has them. It acts on fixed text and on measurement; text blocks, tables, page numbers and TOC entries take the fallback fonts of the document
- a character that no font covers raises `Kalle\Pdf\Exception\UnsupportedTextException`; `Document::setUnsupportedTextBehavior(UnsupportedTextBehavior::Replace)` renders it as U+FFFD from the first chain font that has it or drops it when none does
- same-library import and append carry the fallback fonts of the source over, those of the document and those of its texts, so imported pages keep rendering
- embedded TrueType fonts are written as subsetted `Type0 + CIDFontType2 + Identity-H` fonts based on actual glyph usage in the document
- empty text draws nothing and needs no font
- no bidirectional layout, script-specific shaping or mark attachment; see Text Shaping Scope
- a variable font is registered at one location of its axes by the values on them; see [Variable Font Scope](#variable-font-scope)
- generated PDFs emit `/ToUnicode` CMaps automatically for built-in Helvetica and embedded TrueType fonts within their current supported scopes

## Text Shaping Scope

An embedded TrueType font brings everything its text needs in its own tables, and `kalle/pdf` reads it from there. There is no shaping extension and no third-party library.

Supported today, for the selected font and every fallback font on its own:

- normalisation before the glyphs are chosen, as described under [Unicode Normalisation](#unicode-normalisation)
- substitutions of the font's `GSUB` table: one glyph for another, one glyph for several, alternates, ligatures, and those applied when a context matches (lookup types 1 to 8)
- horizontal adjustments of the font's `GPOS` table: single and pair adjustments, and those applied when a context matches (lookup types 1, 2, 7, 8 and 9); of an adjustment, the horizontal placement and the advance count
- the legacy `kern` table for a font that carries kerning there and not in `GPOS`
- the features a shaper applies by default to horizontal text from left to right: `rvrn` first, then `ccmp`, `locl`, `rlig`, `calt`, `clig`, `liga`, `rclt`, `mark`, `mkmk`, `abvm` and `blwm` for substitutions, and `dist`, `kern`, `curs`, `ltra` and `ltrm` for adjustments on top of those, plus the lookups a font marks as required
- the script of the text, taken from its characters: a text in several scripts is shaped script by script, each with the script of the font that matches its ISO 15924 code, where a digit, a space or a mark takes the script of its neighbours; the tags of the Indic scripts with the numbers 2 and 3 are tried before the plain one, and `DFLT`, `dflt` and `latn` stand in when a font has none of them
- the language of the text through `TextOptions::andLanguage(...)` as a BCP 47 tag such as `de`, `tr` or `zh-Hant`, which selects the language system of the font's scripts, as the Romanian comma below s and t or the Catalan `l·l`; the tag is looked up in the language system tags of the OpenType specification and in the ISO 639 codes, and a text without a language takes the default forms of its script
- the features a text asks for through `TextOptions::andOpenTypeFeatures([...])`, by their tag switched on or off, such as `['tnum' => true]` for tabular figures or `['liga' => false]`; a feature that is on by default is switched off the same way
- the same shaped text wherever text is measured or drawn, so text blocks, tables, page numbers and TOC entries wrap on widths that include kerning and ligatures
- a lookup that names data beyond the font is ignored; a lookup the font states wrongly is dropped and leaves its glyphs as they were

Not supported today:

- the lookups that attach marks to their base or to another mark (`GPOS` lookup types 3 to 6), and `curs`; a mark is drawn where the outline of its glyph sits, which is on top of its base in fonts that design it so. A glyph that a font classes as a mark keeps the advance of its width table, where a shaper gives it none
- the private-use subtags `-hbsc` and `-hbot` of a language tag, which name a script or a language system directly
- script-specific shaping such as Indic, South East Asian or the joining forms of Arabic
- bidirectional text: the glyphs are laid out in the order of the input
- the language and the features of a text in text blocks, tables, page numbers and TOC entries, which take the default forms; `TextOptions` carries both for fixed text and for measurement
- the layout of a variable font at another location than the one it is registered at; see [Variable Font Scope](#variable-font-scope)
- vertical text

## Variable Font Scope

A variable font holds not one design but a range of them. Its `fvar` table names axes such as `wght` for the weight or `opsz` for the optical size, each with a smallest, a default and a largest value, and its other tables say how the glyphs, their advances and the layout move along them. `kalle/pdf` cuts the instance a text asks for and computes it the way the shaper and the rasterizer of a browser do, HarfBuzz and FreeType, so that the text measures and draws as it does there.

Supported today:

- `Document::registerFont()` and `Document::registerFallbackFont()` take the value on each axis by its tag, such as `['wght' => 700.0, 'opsz' => 12.0]`, in the units of the font. The font then stands at that location: its advances, its metrics and its outlines carry the variation, and its layout is the one that applies there
- a value beyond the range of its axis stands at the end of the axis, an axis without a value at its default, and a file registered without values is its default instance
- the same file at another location is another font, with an embedded font program of its own
- `Document::fontVariationAxes(Font $font)` tells the axes of a font by their tag, each with its smallest, default and largest value and whether the font hides it from a user; a font that is not variable has none
- the place on the axes as a browser computes it: the value is normalized to the range from −1 to 1 in single precision, limited to the axis, and mapped through `avar` where the font has one
- advances from `HVAR`, the vertical metrics from `MVAR`, and outlines from `gvar` for simple and composite glyphs, with the points a tuple does not name interpolated as the `IUP` instruction of a font does
- the adjustments of `GPOS` at the location: a device table of the variation index format names a delta set of the variation store of `GDEF`, whose shares are summed in single precision and rounded half up, and the fraction that remains is scaled by the size of the text
- the feature variations of `GSUB` and `GPOS`: a record whose conditions hold replaces features by other ones, and from version 1.1 of the variations on, gives a feature other lookups. A condition is an axis in a range, a value the variation store moves, or the and, the or and the negation of conditions. They are read wherever the font stands, also at its default instance and for a font that is not variable
- the embedded subset of an instance is a static font of its location: its glyphs carry the outlines and the advances there, and its `OS/2` table states the weight and the width of the location
- fallback fonts at a location, so that a text takes a character from a bold fallback font of the same file where its bold main font lacks it

Not supported today:

- a value on an axis the font does not have raises `InvalidFontException`, a value for a font that is not variable `UnsupportedFontException`, and a tag that is not four characters long or a value that is not a finite number `ValidationException`
- the variations of the vertical metrics (`VVAR`), of the hinting program (`cvar`) and of `CFF2` outlines
- a font without an `HVAR` table takes the advances from the four points every glyph carries behind its outline, which stand for its advance and which `gvar` moves. They are rounded as the rasterizer does, where the shaper of a browser sums them in single precision, so that an advance can differ by one unit of the font
- a tuple of `gvar` that names no points at all moves every point, as the OpenType specification reads it; FreeType, which a browser draws with, leaves such a tuple out, so the outlines differ there
- the `STAT` table and the named instances of a font: a font is registered by values, not under the name of an instance

## Unicode Normalisation

The tables come from the Unicode Character Database 18.0.0 and are part of the library.

Supported today:

- a character that no mark follows is shown as it is when the font has it, otherwise as the parts it is made of as far as the font has them, as é is shown as e and an acute accent
- a character with marks behind it is decomposed as far as the font has the parts, the marks are ordered by their combining class, and the character takes back the marks that form a character with it which the font has; a text in decomposed form, as macOS and some databases hand it over, shows the glyphs of the composed characters
- the jamo of Hangul form a precomposed syllable when the font has it, and a syllable the font lacks is shown by its jamo when the font has them
- default-ignorable characters show no glyph, such as the soft hyphen, zero-width spaces and joiners, variation selectors and the byte order mark; the fillers of Hangul are shown all the same

Not supported today:

- default-ignorable characters are dropped from the text, so they are missing when it is copied out of the PDF
- the tone marks of Hangul and the `ljmo`, `vjmo` and `tjmo` features of old Hangul

`tools/generate-unicode-normalization.php` writes the table class from the files of one Unicode version; see its header. The data files are subject to the Unicode License, of which `LICENSE-UNICODE.txt` carries the notice. The same goes for the script of every character, which `tools/generate-unicode-script.php` writes from `Scripts.txt` and `PropertyValueAliases.txt`.

## Text Measurement Scope

Supported today:

- `Document::measureTextWidth(...)`
- `Document::measureTextPositions(...)`: the text is shaped once and `TextPositions` names the place behind every character of it with the width of the text up to it, in PDF points; the width between two of those places is that of the piece of text in between with the kerning and the ligatures at its ends as the whole text shapes them. A consumer that breaks a text into lines itself, as a layout engine does, measures once and reads every piece out of the positions
- built-in Helvetica on the current WinAnsi path
- registered embedded TrueType fonts on the same UTF-8 path used by rendering, including the shaping of Text Shaping Scope: a ligature counts as one glyph and kerning narrows or widens a pair
- fallback fonts, those of the document and those of the text through `TextOptions::andFallbackFonts(...)`: a character is measured with the same font that renders it, and the fonts of a text shape their pieces of it separately
- character spacing through `TextOptions::withCharacterSpacing(...)`; it is added between characters and never after the last one
- the language of the text and the OpenType features it asks for through `TextOptions::andLanguage(...)` and `TextOptions::andOpenTypeFeatures(...)`, as described under [Text Shaping Scope](#text-shaping-scope)
- automatic `/ToUnicode` CMaps for copy/search/extraction fidelity within those same scopes

Not supported today:

- kerning between two fonts, where a run changes from the selected font to a fallback font
- anything beyond Text Shaping Scope

The offsets of `TextPositions` count bytes of the UTF-8 text, and `offsets()` lists them; an offset that is neither the start of the text nor the place behind a character raises `ValidationException`. The widths belong to the whole measured text: a piece carries the kerning and the ligatures it has in that text, so the same characters in another text can be wider or narrower.

Measurement is deterministic and returns widths in PDF points. The advance widths and the kerning of an embedded font are exact, not rounded to thousandths of the font size; a PDF states them with their hundredths, so a viewer places the glyphs where the measurement put them.

## Text Decoration And Font Metrics

Supported today:

- underline through `TextOptions::withUnderline()` and `TextOptions::andUnderline()`
- strikethrough through `TextOptions::withStrikethrough()` and `TextOptions::andStrikethrough()`
- character spacing in PDF points through `TextOptions::withCharacterSpacing(...)`, `TextOptions::andCharacterSpacing(...)` and the `Tc` operator; negative values are allowed
- the same controls on `TextBlockOptions`, so text blocks, table cells, page numbering and TOC entries use them for wrapping and rendering
- decorations are filled rules in the text color that span the whole run, including characters from fallback fonts
- `Document::fontMetrics(?Font $font = null): FontMetrics` exposes ascent, descent, line gap, cap height, x-height and the underline and strikethrough position and thickness per em; multiply by the font size in points
- `FontMetrics::hheaLineMetrics()`, `FontMetrics::typoLineMetrics()` and `FontMetrics::winLineMetrics()` expose the three sets of line metrics a font carries as `LineMetrics` values; the built-in Helvetica has none

A font carries its ascent, descent and line gap three times: in its `hhea` table, as the typographic values of its `OS/2` table, and as the Windows values of that table. A flag in `OS/2`, `USE_TYPO_METRICS`, says which set counts for the font. `Document::fontMetrics()` and the font descriptor of the PDF give the set the font asks for, otherwise the one of `hhea`, and where `hhea` names no ascent and no descent, the Windows ones. That is the rule HarfBuzz follows, so text gets the lines a layout engine gives it. A set that names neither an ascent nor a descent does not count.

The positions of underline and strikethrough come from the font tables (`post`, `OS/2`); values a font does not declare are synthesized the way font engines do it. All values are those of the tables; at another location of a variable font, those its `MVAR` table moves follow the location.

## Color And Fill Scope

Supported today:

- `Color::rgb(int $r, int $g, int $b)`
- `TextOptions::withColor(...)` and `TextOptions::andColor(...)`
- text-block color via `TextBlockOptions`
- line stroke color via `LineStyle`
- rectangle stroke color, fill color and stroke+fill via `RectangleStyle`

PDF output currently uses device RGB operators:

- `rg` for non-stroking color
- `RG` for stroking color
- `f` for fill-only rectangles
- `B` for stroke+fill rectangles

Not supported today:

- transparency or alpha
- gradients or patterns
- grayscale convenience APIs
- CMYK or ICC-based color spaces
- arbitrary path paint rules beyond stroked lines and rectangles

## Text Block Scope

Supported today:

- `Page::drawTextBlock(...)`
- `Page::drawTextBlockFragment(...)`
- `Page::continueTextBlockFragment(...)`
- `Document::flowTextBlock(...)` with one start page, one first region and one repeated continuation region
- built-in Helvetica and registered embedded TrueType fonts
- left, center and right alignment
- deterministic wrapping inside a fixed width
- padding around the content area via `Padding`
- optional background and border via `RectangleStyle`
- `TextBlockResult` with rendered line count, content height, outer box width/height and final baseline `y`
- `TextBlockFragmentResult` with rendered metrics plus optional `TextBlockContinuation`
- kerning and ligatures of the font through the shared measurement path, so lines wrap on the widths they are drawn with

Wrapping rules are intentionally narrow and explicit:

- the provided `width` always means content width, not outer box width
- explicit newlines are preserved
- spaces and tabs act as wrap opportunities and collapse to single spaces between tokens
- leading and trailing spaces inside each newline-delimited paragraph are ignored
- a paragraph is shaped in one piece, as a layout engine shapes it, and a line takes as many words as fit by the width of its part of it; so the kerning between the words counts for the break and for the alignment, and a line is never wider than it is drawn
- tokens that do not fit on an empty line are split deterministically at character boundaries
- if a single character is wider than the available width, it is placed alone on a line
- optional background and border are drawn around the padded outer box before text rendering
- fragment `maxHeight` refers to the available outer block height, including padding when configured
- fragment continuation preserves the wrapped remaining lines for manual rendering on a later page
- if no line fits inside the available fragment height, nothing is rendered and the full remaining content stays in the continuation
- document-level auto-flow reuses the same fragment/continuation path instead of introducing a second pagination system
- auto-created continuation pages reuse the start page size and are inserted after the last page used by the flow

Not supported today:

- general automatic page-break management beyond the current single-block flow helper
- arbitrary flowing across pages beyond one start region and one repeated continuation region
- arbitrary multi-region flow plans, headers/footers or a general document layout engine
- rounded corners or clipping
- justification or vertical alignment
- script-specific shaping or bidirectional text in a block
- rich text spans within one block

## Page Template Scope

Supported today:

- `PageTemplate` with `apply(Page $page): void`
- `Document::setDefaultPageTemplate(...)`
- eager template application at page creation time through the existing public `Page` API
- repeated static decoration on pages created by `Document::addPage(...)`
- repeated static decoration on continuation pages auto-created by `Document::flowTextBlock(...)` and `Document::flowTable(...)`

Important semantics:

- templates are applied only to pages created after the default template is set
- existing pages are not retroactively modified
- templates are static and eager, not deferred to write time
- template operations participate in the same page operation ordering as all other content

Not supported today:

- dynamic page numbers or total-page placeholders
- deferred write-time templating
- first-page, continuation-page, odd/even or section-aware variants
- a header/footer engine or a general template DSL

## Page Numbering Scope

Supported today:

- `PageSelection::all()`, `PageSelection::from(...)` and `PageSelection::between(...)` with 1-based page positions
- `PageNumberRegion`
- `PageNumberOptions`
- `PageNumberResult`
- `Document::numberPages(...)`
- left, center and right alignment inside a fixed numbering region
- optional prefix, suffix, custom font size and existing `TextOptions`
- optional eager current-of-total formatting via `withCurrentOfTotal(...)`
- numbering after regular page creation, auto-flow-created pages and page-template decoration

Important semantics:

- numbering applies only to the pages that exist at call time
- numbering uses the current document page order
- selections are evaluated against the current 1-based page order
- `PageSelection::from(2)` is the practical skip-cover-page case
- `PageSelection::between(2, 10)` is inclusive and is truncated at the current document end if needed
- numbering is eager and explicit: it appends text operations to each current page
- pages added later are not automatically numbered
- calling the helper again stamps additional numbering text again
- if current-of-total formatting is enabled, the total refers to the selected numbered page set, not the full document page count

Not supported today:

- deferred placeholders
- `Page X of Y`
- automatic renumbering after later page insertions or deletions
- odd/even, first-page or section-aware variants
- a header/footer engine

## Table Scope

Supported today:

- `Table`, `TableColumn`, `TableRow`, `TableCell`
- `TableOptions`, `TableResult`, `TableContinuation` and `TableFragmentResult`
- `TableFlowPlan`, `TableFlowResult` and `Document::flowTable(...)`
- `Page::drawTable(...)`
- `Page::drawTableFragment(...)`
- `Page::continueTableFragment(...)`
- deterministic fixed, flex and mixed fixed+flex column sizing
- one optional header row plus body rows
- wrapped text-only cells
- header/body section styling via `TextBlockOptions`
- cell padding, text color, background and border styling through existing value objects

Important semantics:

- `x` and `y` define the top-left outer corner of the table
- fixed columns consume their explicit widths first
- remaining width is distributed deterministically across flex columns by weight
- if fixed widths exceed the available table width, rendering fails clearly instead of silently shrinking columns
- row height is the maximum outer cell height in the row
- cell text is top-aligned within the row
- `drawTableFragment(...)` interprets `maxHeight` as the available outer fragment height
- whole body rows remain atomic; rows are not split across fragments
- continuation fragments automatically repeat the optional single header row
- if the next body row cannot fit into an otherwise empty fragment region, rendering fails clearly instead of splitting the row
- `Document::flowTable(...)` reuses the same fragment/continuation path with one first region and one repeated continuation region
- auto-created continuation pages reuse the start page size and receive the current default page template
- continuation flow regions must fit the repeated header plus at least one body row or the flow fails clearly
- rendering stays eager on pages; document-level table flow is still a narrow helper, not a general layout engine

Not supported today:

- row spans or column spans
- images in cells
- rich text in cells
- nested tables
- vertical alignment inside cells
- arbitrary multi-region table layout or a general structured-content flow engine

## Mixed Content Flow Scope

Supported today:

- `ContentSequence`
- `ContentFlowPlan` and `ContentFlowResult`
- `Document::flowContent(...)`
- `TextContentBlock`
- `ImageContentBlock`
- `ImageBlockOptions`
- `TableContentBlock`
- `SpacerBlock`
- one ordered vertical sequence rendered from top to bottom
- one start page, one first region and one repeated continuation region
- reuse of existing text-block and table fragment/continuation semantics plus atomic image placement

Important semantics:

- `FlowRegion::y` is interpreted as the current top edge of the available flow region
- blocks consume height vertically from that top edge downward
- text blocks reuse the existing text fragment path and keep their current wrapping, padding and color semantics
- image blocks are atomic, preserve aspect ratio, default to fit-to-region-width and can apply an optional max render height plus left/center/right alignment
- tables reuse the existing table fragment path and keep current row-atomic fragmentation plus repeated single-header behavior
- spacers are explicit fixed-height blocks with no margin collapsing or implicit spacing rules
- if the current page cannot fit the next minimum viable fragment, the helper moves to an auto-created continuation page
- if the continuation region cannot fit the current block type's minimum viable fragment, the helper fails clearly

Not supported today:

- arbitrary drawing blocks as flow blocks
- image fragmentation, cropping, rotation or arbitrary transforms
- side-by-side columns, floating content or nested flow containers
- a general region manager or full layout engine

## Navigation Scope

Supported today:

- `Page::addLink(...)` with `LinkRect` and `LinkTarget`
- `Page::addAnchor(...)` with reusable `Anchor` handles
- external URL links
- internal page links to the top of an existing page
- internal page links to a specific vertical page position
- internal links to reusable anchors
- `Document::addOutline(...)` with typed `OutlineItem` trees
- outline targets to pages, page positions, anchors and URLs
- `Document::drawOutlineTableOfContents(...)` and `continueOutlineTableOfContents(...)`
- `Document::insertOutlineTableOfContentsBefore(...)` with `TableOfContentsPagePlan`
- proper PDF link annotations and outline objects

Important semantics:

- links are eager page mutations and independent from text rendering
- link rectangles use PDF points and describe explicit clickable areas
- anchors bind a page plus a vertical PDF-point destination and are resolved eagerly during output
- internal page and anchor targets must belong to the same document
- outlines are stored in insertion order and resolved against the current page order during output
- outline trees are written in deterministic parent/child/sibling order and are expanded by default
- visible TOCs are generated eagerly from the current outline tree, render clickable rows and keep page numbers eager for internal targets only
- visible TOCs can optionally render dotted leaders for internal page-number rows; URL rows still omit page numbers and leaders
- visible TOCs can still be rendered manually into explicit caller-provided pages and regions with manual continuation
- `insertOutlineTableOfContentsBefore(...)` dry-runs the current outline tree against assumed inserted TOC page counts until the final TOC page count stabilizes, then inserts and renders the TOC eagerly once
- inserted pages are eager document-bound pages immediately and default to the reference page size when no explicit size is provided
- duplicated pages are new document-bound pages inserted immediately after the source page, copy the source page's rendered content operations and page-local link regions and do not re-apply the current default page template
- duplicated page-local links keep the same targets as the source page used; document-level outlines, visible TOCs and public anchor handles are not duplicated automatically
- appended pages are new target-document pages created from another in-memory `kalle/pdf` document, import page-local content and link regions and remap internal page/page+y/anchor links within the appended page set
- `appendDocument(...)` does not import document-level outlines from the source document and does not regenerate already eager visible TOCs or page numbers
- page reordering changes only the current document order; existing page handles, page content and navigation targets remain bound to the same `Page` objects
- page deletion removes one page from the current document order only when no surviving link or outline target would still point to that page or anchors on it
- removed pages stop belonging to the document for later structure operations, while surviving pages keep their identity and content unchanged
- detached pages are rejected by later document-structure APIs and by navigation mutations that require live page targets such as `Page::addLink(...)` and `Page::addAnchor(...)`
- eager page numbers and already rendered visible TOCs are not auto-updated after later page reordering or deletion unless the helper is run again

Not supported today:

- arbitrary annotation types
- notes, file attachments, rich media or JavaScript actions
- named destination trees or a destination-management API
- x/y/zoom/fit-mode configuration APIs beyond the current page-top and page+y helpers
- outline style/color customization, collapsed-state configuration, odd/even variants or a header/footer engine
- automatic TOC generation beyond the current outline-tree before-reference helper, automatic renumbering/re-rendering after page reordering or deletion, or a general tab-stop/leader engine

## Image Support Matrix

| Format | Supported today | Unsupported today |
| --- | --- | --- |
| JPEG | 8-bit grayscale, 8-bit RGB | CMYK and other JPEG color models |
| PNG | every color type (grayscale, RGB, palette, grayscale+alpha, RGBA), bit depths 1/2/4/8/16, Adam7 interlacing and `tRNS` transparency | animation, color management (`gAMA`, `iCCP` and `sRGB` chunks are ignored) |

PNG alpha becomes a separate 8-bit soft-mask image (`/SMask`) with the same dimensions, and palette PNGs become indexed color spaces. Non-interlaced grayscale, RGB and palette PNGs without transparency are handed to PDF unchanged as PNG predictor data; everything else is decoded. Decoding requires the `zlib` extension. Decoded rows are deflated twice, as they are and each as its difference to the row above, and the smaller stream is kept, which makes photographs with alpha smaller while flat images stay as they are.

Image data is reused deterministically within one document when the same underlying image content is placed more than once.

## Metadata Support

Supported today through the PDF `/Info` dictionary:

- `Title`
- `Author`
- `Subject`
- `Keywords`

Not supported today:

- XMP metadata
- creator and producer fields
- creation and modification timestamps
- standards-specific metadata layers

The `/Info` object is only written when at least one metadata field is set.

## Validation and Errors

At a high level:

- invalid numeric public API inputs raise `Kalle\Pdf\Exception\ValidationException`
- invalid RGB channel values raise `Kalle\Pdf\Exception\ValidationException`
- invalid padding values raise `Kalle\Pdf\Exception\ValidationException`
- invalid fragment max heights raise `Kalle\Pdf\Exception\ValidationException`
- invalid flow regions, foreign start pages or non-viable continuation regions raise `Kalle\Pdf\Exception\ValidationException`
- invalid page-number regions, starting numbers or page-number font sizes raise `Kalle\Pdf\Exception\ValidationException`
- invalid or empty page selections raise `Kalle\Pdf\Exception\ValidationException`
- invalid table widths, fragment heights, column definitions, row/cell mismatches, over-padded cell widths, non-fitting whole rows or non-viable continuation table-flow regions raise `Kalle\Pdf\Exception\ValidationException`
- template application failures surface through the same existing page-operation exceptions
- missing or unreadable fonts raise `Kalle\Pdf\Exception\InvalidFontException`
- unsupported font formats raise `Kalle\Pdf\Exception\UnsupportedFontException`
- characters that neither the selected font nor any fallback font covers raise `Kalle\Pdf\Exception\UnsupportedTextException` unless `UnsupportedTextBehavior::Replace` is set
- non-finite character spacing raises `Kalle\Pdf\Exception\ValidationException`
- invalid text-block widths or line heights raise `Kalle\Pdf\Exception\ValidationException`
- missing or unreadable images raise `Kalle\Pdf\Exception\InvalidImageException`
- unsupported image formats and animated PNGs raise `Kalle\Pdf\Exception\UnsupportedImageException`
- malformed PNG data raises `Kalle\Pdf\Exception\InvalidImageException`
- `Document::output()` without pages raises `Kalle\Pdf\Exception\InvalidDocumentException`
- `Document::save()` raises `Kalle\Pdf\Exception\WriteFailure` for empty paths, directory targets or write failures

The alpha validates obvious invalid inputs, but it does not reject operations just because they fall outside the visible page area.

## Examples and Tests

Run the examples:

```bash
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
```

Run the full test suite:

```bash
composer test
```

Run only unit tests:

```bash
composer test:unit
```

Run only integration tests:

```bash
composer test:integration
```

Run the full QA suite:

```bash
composer qa
```

## Docker

`compose.yml` provides the supported PHP versions with the required extensions and Composer:

```bash
docker compose run --rm php83 composer test
docker compose run --rm php84 composer qa
```

Resolve the lock file through `php83`, because a resolution made on a newer PHP can pin packages that do not install on PHP 8.3:

```bash
docker compose run --rm php83 composer update
```

## Documentation

- [Architecture](docs/architecture.md)
- [Alpha Scope](docs/alpha-scope.md)
- [Examples](examples/README.md)
- [Contributing](CONTRIBUTING.md)
- [Changelog](CHANGELOG.md)

## Licenses

`kalle/pdf` is under the MIT License. The Unicode tables of the library are generated from the Unicode Character Database, which is subject to the Unicode License; `LICENSE-UNICODE.txt` carries the notice. The test fonts are Noto Sans and Noto Mono under the SIL Open Font License; their notices are next to them in `tests/Fixtures/fonts`.
