# Changelog

All notable changes to `kalle/pdf` are documented in this file.

The project uses a simple changelog with explicit alpha scope notes instead of release marketing.

## [Unreleased]

### Added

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

### Fixed

- The lock file installs again on PHP 8.3; the symfony packages stay on 7.4 instead of 8.0
- Empty text no longer makes `Document::output()` fail with a missing `/ToUnicode` mapping when no other text uses the same font
- Glyph tables of fonts with a `cmap` format 4 subtable are built from the segments instead of probing all 65536 code points, which cuts a typical font registration from about 165 ms to below 1 ms

### Still Explicitly Not Included

- General automatic page-break management beyond the current single-block flow helper, justification, shaping, kerning or rich-text layout
- Transparency, gradients, CMYK, ICC profiles or general path styling
- Unicode shaping, bidi, kerning or color emoji fonts beyond the current per-character fallback path
- Arbitrary PDF editing, selective external page-range import, forms, signatures or standards layers

## [0.1.0-alpha1] - 2026-04-17

### Added

- Deterministic PDF writer with catalog, pages tree, cross-reference table, trailer and `%%EOF`
- Multi-page documents with explicit `PageSize` support and A4 as the default
- Fixed-position text rendering with built-in Helvetica
- Basic stroked vector drawing with lines and rectangles
- JPEG image embedding as PDF image XObjects
- PNG image embedding for a narrow supported subset
- Optional PDF `/Info` metadata via `setTitle()`, `setAuthor()`, `setSubject()` and `setKeywords()`
- Domain-specific exceptions for validation, image failures, document state and write failures
- PHPUnit unit and integration coverage plus a simple example script

### Supported in This Alpha

- PHP 8.3 and 8.4
- Blank pages, text, stroked vector primitives, JPEG, narrow PNG subset and `/Info` metadata
- Deterministic output where reasonable for fixture-based tests

### Explicitly Not Included

- HTML or CSS rendering
- PDF import, merge, split or stamping
- Embedded fonts, Unicode shaping or text measurement
- Fill operations, colors, transforms or clipping
- PNG transparency, palette PNG or interlaced PNG
- Forms, signatures, encryption, PDF/A or PDF/UA
