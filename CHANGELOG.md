# Changelog

All notable changes to `kalle/pdf` are documented in this file.

The project uses a simple changelog with explicit alpha scope notes instead of release marketing.

## [Unreleased]

### Added

- `TextOptions::andLanguage()` names the language of a text as a BCP 47 tag and selects the language system of the font's scripts, as the Romanian forms of s and t with a comma below or the Catalan `l·l`
- `TextOptions::andOpenTypeFeatures()` switches OpenType features of a text on or off by their tag, such as `tnum` for tabular figures, and switches a default feature such as `liga` off
- `Document::measureTextPositions()` measures a text once and gives `TextPositions`, which names the place behind every character with the width of the text up to it; the width between two of those places is that of the piece in between with the kerning and ligatures at its ends as the whole text shapes them, for a consumer that breaks a text into lines itself. The class was internal and named its offsets only for the text blocks of the library
- `Document::registerFont()` and `Document::registerFallbackFont()` take the characters a file shows as ranges of code points, as the `unicode-range` of a CSS `@font-face` rule limits a file: the font takes no character outside them, neither as it is nor as its parts, and the same file under other ranges is another font
- `TextOptions::andFallbackFonts()` gives a text its own fallback fonts for fixed text and measurement, which come before the fallback fonts of the document
- Instances of a variable font: `Document::registerFont()` and `Document::registerFallbackFont()` take the value on each axis by its tag, such as `['wght' => 700.0, 'opsz' => 12.0]`, and the font stands at that location, with its advances, metrics, outlines and layout as the shaper and the rasterizer of a browser give them. The same file at another location is another font, and `Document::fontVariationAxes()` tells the axes of a font. Read are `fvar` and `avar` for the place on the axes, `HVAR` and `MVAR` for advances and metrics, `gvar` for the outlines of simple and composite glyphs, the variation store of `GDEF` for the adjustments of `GPOS`, and the feature variations of `GSUB` and `GPOS` up to version 1.1 with their conditions

### Changed

- A text finds its fonts as a browser shapes a text of a font family: the chain is gone through in order and every font takes the characters that it shows of those still open, a character with the marks behind it being one piece, so that such a character never splits over two fonts. Before, every normalised character went to the first font that had it
- A font's layout is read for the script of the text: the script of every character comes from the Unicode Character Database, a text in several scripts is shaped script by script, and each takes the script of the font that fits its tag, with `DFLT`, `dflt` and `latn` standing in. Before, the default language systems of all scripts of a font were merged and applied to every text
- The features a shaper applies by default are complete: `rvrn` acts before all others, and `locl`, `mark`, `mkmk`, `abvm`, `blwm`, `curs`, `ltra` and `ltrm` join the ones that were already on; the features that place marks and `curs` change nothing in a line of a PDF
- A `kern` table of a font stands in for `GPOS` kerning only when no positioning feature of the language system of the text kerns, not when another language system of the font does
- The variation deltas of a `GPOS` adjustment keep their fraction, as a browser keeps it in positions of a sixteenth of a pixel: a kerning delta of −2.5 is −2.5 and not −3, since the shaper of a browser rounds half towards positive infinity
- Shaping is several times faster with the same results: a lookup is tried at the glyphs it starts with, those in the coverage of its subtables; the place of a glyph in a coverage table and its class in a class definition are found once and kept; a ligature set is read for the ligatures that go on with the glyph behind the ligand; and the writer encodes a run once where it asked for the same run in four passes. Inter, whose layout has 90 substitution and 10 positioning lookups, is shaped about thirteen times faster: 5,760 characters take 52 ms instead of 699 ms on one core of PHP 8.5, and a document of six pages of it is laid out and written in 0.9 s instead of 3.5 s

### Fixed

- A context of the third format, in `GSUB` and in `GPOS`, read its lookup records from the place of its coverage offsets. The format states the count of its records behind the count of its glyphs, then the coverage offsets, and the records behind them. Such a context did nothing, as Inter's `A` with an enclosing square or a diamond behind it, which the font shows as a character of its own

## [0.1.0-alpha2] - 2026-12-16

### Changed

- The advance widths and the kerning of an embedded font are no longer rounded to thousandths of the font size: text is measured with the exact values, a PDF states the widths with their hundredths in `/W` and the kerning with two decimals in the text array, and a viewer places the glyphs where the measurement put them
- Text blocks shape a paragraph in one piece, as a layout engine does, and break the lines by the shaped width of each line, so the kerning between the words counts for the break and for the alignment; before, the widths of the words were added up and a line could be up to two points wider than it was drawn
- PNG rows that the library decodes, those with alpha or interlacing, are deflated as they are and as their difference to the row above, and the smaller stream is kept; photographs with alpha take about a fifth to a quarter less space and flat images stay as they are. A stream whose rows stay as they are is written without `DecodeParms`; before, the color rows carried a filter type of none before every row

### Fixed

- Shaping grew quadratically with the length of a text, because the glyphs were copied before every glyph for the case that a lookup cannot be read; the copy is taken once per lookup, which makes a text of 16,000 characters three times faster

## [0.1.0-alpha1] - 2026-12-15

### Added

- Deterministic PDF writer with catalog, pages tree, cross-reference table, trailer and `%%EOF`
- Multi-page documents with explicit `PageSize` support and A4 as the default
- Fixed-position text rendering with built-in Helvetica
- Basic stroked vector drawing with lines and rectangles
- JPEG image embedding as PDF image XObjects
- Optional PDF `/Info` metadata via `setTitle()`, `setAuthor()`, `setSubject()` and `setKeywords()`
- Domain-specific exceptions for validation, image failures, document state and write failures
- PHPUnit unit and integration coverage plus a simple example script
- Embedded TrueType font registration with deterministic document-level reuse
- Text width measurement for built-in Helvetica and registered embedded TrueType fonts
- Fixed-width text blocks with deterministic wrapping and left, center and right alignment
- RGB text color, RGB stroke color and rectangle fill modes
- Text-block padding plus optional background and border via the existing rectangle styling path
- Height-bounded text-block fragments with typed continuation objects for manual multi-page flow
- Document-level text flow with typed regions and auto-created continuation pages
- Static default page templates applied eagerly to newly created pages
- Eager document-level page numbering across existing pages
- Selected-range eager page numbering plus eager current-of-total formatting
- Structured single-page table rendering with typed rows, columns and cells
- Height-bounded table fragments with typed continuation objects for manual multi-page table flow
- Document-level table flow built on the existing table fragment/continuation path
- Document-level mixed-content flow for ordered sequences of text blocks, images, tables and spacers
- Document-owned image and font asset stores plus immutable write-time snapshots for writing
- Clickable URL/page link annotations plus flat document outlines/bookmarks
- Automatic `/ToUnicode` CMaps for built-in Helvetica and embedded TrueType fonts within the current WinAnsi text scope
- UTF-8 text input for embedded TrueType fonts via a simple Unicode codepoint-to-glyph path while built-in Helvetica stays on WinAnsi
- Automatic glyph-usage-based subsetting for embedded TrueType fonts on the composite Type0/CIDFontType2 path
- External PDF append from classic non-encrypted PDF files on disk via `Document::appendPdf(...)`
- PNG support for every color type, bit depths 1/2/4/8/16, Adam7 interlacing and `tRNS` transparency, with alpha written as PDF soft masks and palette images as indexed color spaces
- Ordered fallback fonts via `Document::registerFallbackFont(...)`: every character the selected font lacks is taken from the first fallback font that has it, with one shared resolution for rendering, measurement, resource planning, subsetting and `/ToUnicode`
- `cmap` format 12 for embedded TrueType fonts and their subsets, so code points beyond the BMP such as emoji can come from a fallback font
- `Document::setUnsupportedTextBehavior(UnsupportedTextBehavior::Replace)` to render uncovered characters as U+FFFD or drop them instead of failing
- Underline and strikethrough via `TextOptions` and `TextBlockOptions`, drawn as rules from the font metrics across the whole run
- Character spacing via `TextOptions` and `TextBlockOptions`, included in measurement and line breaking
- Vertical font metrics via `Document::fontMetrics(...)` with ascent, descent, line gap, cap height, x-height and underline/strikethrough values per em
- Docker Compose services `php83` and `php84` with Composer and the required extensions for local QA
- Declared requirements for the `mbstring` and `zlib` extensions
- Ligatures, kerning and the other default substitutions and horizontal adjustments of embedded TrueType fonts, read from their `GSUB` and `GPOS` tables in plain PHP, and from the legacy `kern` table where a font carries its kerning there; fixed text, text blocks, tables, page numbers and TOC entries are measured and drawn with them
- Normalisation of text for embedded fonts the way a shaping engine does it: a character a font lacks is shown by the parts it is made of, decomposed input such as an e followed by a combining acute accent shows the glyph of é, marks are ordered by their combining class, and the jamo of Hangul form the syllable a font has
- Default-ignorable characters such as the soft hyphen, zero-width spaces and joiners, variation selectors and the byte order mark show no glyph
- `tools/generate-unicode-normalization.php`, which writes the Unicode tables of the library from the files of one Unicode version; the tables are of Unicode 18.0.0 and subject to the Unicode License in `LICENSE-UNICODE.txt`
- `/ToUnicode` mappings for a character that a font takes apart into several glyphs: it keeps its first glyph where it can, and its glyphs stand for their own characters where another character claims that glyph, so copy and search find "Dž" for ǅ
- Text with kerning or shifted glyphs is written with `TJ` instead of `Tj`, and `/W` carries the width of every glyph that is drawn
- `LineMetrics` and `FontMetrics::hheaLineMetrics()`, `FontMetrics::typoLineMetrics()` and `FontMetrics::winLineMetrics()`, which expose the three sets of line metrics a font carries per em

### Changed

- The ascent, descent and line gap of an embedded font are the set the font asks for by its `USE_TYPO_METRICS` flag, otherwise those of its `hhea` table, and where `hhea` names no ascent and no descent, the Windows ones, as HarfBuzz gives them. Before, the typographic values of `OS/2` were taken regardless of the flag, which gave fonts such as Roboto, Lato, Liberation Sans and DejaVu Sans lines of another height than a layout engine gives them. The font descriptor of the PDF carries the same values.

### Fixed

- The lock file installs again on PHP 8.3; the symfony packages stay on 7.4 instead of 8.0
- Empty text no longer makes `Document::output()` fail with a missing `/ToUnicode` mapping when no other text uses the same font
- Glyph tables of fonts with a `cmap` format 4 subtable are built from the segments instead of probing all 65536 code points, which cuts a typical font registration from about 165 ms to below 1 ms
- A soft hyphen no longer shows the hyphen glyph of a font in the middle of a word

### Supported in This Alpha

- PHP 8.3 and 8.4
- Deterministic output where reasonable for fixture-based tests

### Still Explicitly Not Included

- HTML or CSS rendering
- General automatic page-break management beyond the current single-block flow helper, justification or rich-text layout
- Transparency, gradients, CMYK, ICC profiles or general path styling
- Script-specific shaping, bidirectional text, the attachment of marks by `GPOS`, variable font instances or color emoji fonts
- Arbitrary PDF editing, selective external page-range import, forms, signatures or standards layers
