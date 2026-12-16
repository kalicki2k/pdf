<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Internal\Font\FontAssetCollection;
use Kalle\Pdf\Internal\Font\TrueTypeFontAsset;
use Kalle\Pdf\Internal\Writer\PdfLiteralString;
use Kalle\Pdf\UnsupportedTextBehavior;
use LogicException;
use WeakMap;

final class TextEncoder
{
    private const int REPLACEMENT_CODE_POINT = 0xFFFD;

    private readonly FontAssetCollection $fontAssets;

    /** @var array<string, TrueTypeFontAsset> */
    private array $embeddedFonts = [];
    /** @var WeakMap<TextRun, list<EncodedText>> the segments of the runs encoded so far */
    private WeakMap $encoded;

    public function __construct(
        ?FontAssetCollection $fontAssets = null
    ) {
        $this->fontAssets = $fontAssets ?? FontAssetCollection::empty();
        $this->encoded = new WeakMap();
    }

    /**
     * Encodes a run into a single string and therefore cannot be used once a fallback font takes part of the run.
     *
     * @throws UnsupportedTextException
     */
    public function encode(TextRun $textRun): string
    {
        $segments = $this->encodeBytes($textRun);

        if (count($segments) > 1) {
            throw new LogicException('Text that spans more than one font cannot be encoded into a single string.');
        }

        if ($segments === []) {
            return '';
        }

        $encodedText = $segments[0];

        if ($encodedText->isHexEncoded()) {
            return strtoupper(bin2hex($encodedText->bytes()));
        }

        return PdfLiteralString::escape($encodedText->bytes());
    }

    /**
     * Splits a run into consecutive single-font segments, as a browser shapes a text of a font family. The
     * chain of the font of the text, its fallback fonts and the fallback fonts of the document is gone through
     * in order, and every font takes the characters that it shows of those still open, a character with the
     * marks behind it as one piece; a character that a font lacks it shows as its parts where it has them.
     * Every font shapes its piece of the text on its own, so ligatures and kerning apply within a segment
     * only. Empty text yields no segments. A run is encoded once while its object lives: a writer asks for the
     * same runs in several passes.
     *
     * @return list<EncodedText>
     *
     * @throws UnsupportedTextException
     */
    public function encodeBytes(TextRun $textRun): array
    {
        return $this->encoded[$textRun] ??= $this->encodeRun($textRun);
    }

    /**
     * @return list<EncodedText>
     *
     * @throws UnsupportedTextException
     */
    private function encodeRun(TextRun $textRun): array
    {
        try {
            // A text of characters that show no glyph alone, such as soft hyphens, yields no segment.
            return array_values(array_filter(
                $this->encodeForFont($textRun),
                static fn (EncodedText $segment): bool => $segment->bytes() !== ''
            ));
        } catch (UnsupportedTextException) {
            // At least one character needs another font or a replacement, so the run is resolved piece by piece.
        }

        $fallbackFonts = $textRun->fallbackFonts();

        foreach ($this->fontAssets->fallbackFonts() as $fallbackFont) {
            $fallbackFonts[] = FontReference::embedded($fallbackFont);
        }

        $codePoints = [];
        $textEnds = [];
        $offset = 0;

        foreach ($this->characters($textRun->text()) as $character) {
            $codePoints[] = mb_ord($character, 'UTF-8');
            $offset += strlen($character);
            $textEnds[] = $offset;
        }

        $count = count($codePoints);

        if ($count === 0) {
            return [];
        }

        // A character and the marks behind it are shown by one font or by none. The pieces are named by the
        // index of their first character and end where the next one starts.
        $clusterOf = [];
        $clusters = [];

        foreach ($codePoints as $index => $codePoint) {
            if ($clusters === [] || !UnicodeNormalization::isMark($codePoint)) {
                $clusters[] = $index;
            }

            $clusterOf[$index] = $clusters[count($clusters) - 1];
        }

        $chain = [$textRun->font(), ...$fallbackFonts];
        /** @var array<int, int> $fontOfCluster for each shown piece the font of the chain that shows it, by its index in the chain */
        $fontOfCluster = [];
        $open = array_fill_keys($clusters, true);

        foreach ($chain as $fontIndex => $font) {
            if ($open === []) {
                break;
            }

            $missing = $this->clustersWithoutGlyph($font, $codePoints, $clusterOf, $clusters, $open);
            $stillOpen = [];

            foreach (array_keys($open) as $cluster) {
                if (isset($missing[$cluster])) {
                    $stillOpen[] = $cluster;
                } else {
                    $fontOfCluster[$cluster] = $fontIndex;
                }
            }

            $open = array_fill_keys($stillOpen, true);
        }

        $replacement = null;

        if ($open !== []) {
            if ($this->fontAssets->unsupportedTextBehavior() === UnsupportedTextBehavior::Fail) {
                throw new UnsupportedTextException(sprintf(
                    'Character U+%04X is not covered by font "%s" or any of the %d registered fallback fonts.',
                    $codePoints[array_key_first($open)],
                    $this->fontLabel($textRun->font()),
                    count($fallbackFonts)
                ));
            }

            $replacement = $this->fontForCharacter($chain, self::REPLACEMENT_CODE_POINT);
        }

        $scripts = UnicodeScript::resolve($codePoints);
        /** @var list<array{font: FontReference, codePoints: list<int>, textEnds: list<int>, scripts: list<string>}> $groups */
        $groups = [];

        foreach ($clusters as $position => $cluster) {
            $to = $clusters[$position + 1] ?? $count;
            $fontIndex = $fontOfCluster[$cluster] ?? null;

            if ($fontIndex === null) {
                // A piece that no font shows stands as the replacement character where a font has it, otherwise it is left out.
                if ($replacement === null) {
                    continue;
                }

                $font = $replacement;
                $codePointsOfPiece = [self::REPLACEMENT_CODE_POINT];
                $ends = [$textEnds[$to - 1]];
                $scriptsOfPiece = [$scripts[$cluster]];
            } else {
                $font = $chain[$fontIndex];
                $codePointsOfPiece = array_slice($codePoints, $cluster, $to - $cluster);
                $ends = array_slice($textEnds, $cluster, $to - $cluster);
                $scriptsOfPiece = array_slice($scripts, $cluster, $to - $cluster);
            }

            // Neighbouring pieces of one font are shaped together, also over one that is left out.
            $last = $groups === [] ? null : $groups[count($groups) - 1];

            if ($last !== null && $last['font']->key() === $font->key()) {
                array_push($last['codePoints'], ...$codePointsOfPiece);
                array_push($last['textEnds'], ...$ends);
                array_push($last['scripts'], ...$scriptsOfPiece);
                $groups[count($groups) - 1] = $last;

                continue;
            }

            $groups[] = ['font' => $font, 'codePoints' => $codePointsOfPiece, 'textEnds' => $ends, 'scripts' => $scriptsOfPiece];
        }

        return array_values(array_filter(
            array_map(
                fn (array $group): EncodedText => $this->createSegment($textRun, $group['font'], $group['codePoints'], $group['textEnds'], $group['scripts']),
                $groups
            ),
            static fn (EncodedText $segment): bool => $segment->bytes() !== ''
        ));
    }

    /**
     * The pieces of a text that a font does not show: one of their characters has no glyph in it after the font
     * took the characters apart as far as it has the parts. A character that shows no glyph, such as a soft
     * hyphen, does not count.
     *
     * @param list<int> $codePoints
     * @param array<int, int> $clusterOf for each character the first one of its piece
     * @param list<int> $clusters the first character of every piece, in the order of the text
     * @param array<int, true> $open the pieces still to show, by their first character
     *
     * @return array<int, true> the pieces the font does not show, by their first character
     */
    private function clustersWithoutGlyph(FontReference $font, array $codePoints, array $clusterOf, array $clusters, array $open): array
    {
        $missing = [];

        if ($font->isBuiltIn()) {
            $count = count($codePoints);

            foreach ($clusters as $position => $cluster) {
                if (!isset($open[$cluster])) {
                    continue;
                }

                for ($index = $cluster, $to = $clusters[$position + 1] ?? $count; $index < $to; $index++) {
                    if (WinAnsiEncoding::byteForCodePoint($codePoints[$index]) === null) {
                        $missing[$cluster] = true;

                        break;
                    }
                }
            }

            return $missing;
        }

        $embeddedFont = $this->embeddedFont($font);

        foreach (FontShaper::characters($embeddedFont, $codePoints) as $character) {
            if (!$embeddedFont->hasGlyph($character['character'])) {
                $missing[$clusterOf[$character['index']]] = true;
            }
        }

        return $missing;
    }

    /**
     * @return list<EncodedText>
     *
     * @throws UnsupportedTextException
     */
    private function encodeForFont(TextRun $textRun): array
    {
        $text = $textRun->text();
        $font = $textRun->font();

        if ($font->isBuiltIn()) {
            return $text === '' ? [] : [WinAnsiEncoding::encode($text)];
        }

        $codePoints = [];
        $textEnds = [];
        $offset = 0;

        foreach ($this->characters($text) as $character) {
            $codePoints[] = mb_ord($character, 'UTF-8');
            $offset += strlen($character);
            $textEnds[] = $offset;
        }

        if ($codePoints === []) {
            return [];
        }

        $embeddedFont = $this->embeddedFont($font);

        foreach ($codePoints as $codePoint) {
            if ($embeddedFont->glyphIdForCodePoint($codePoint) === 0) {
                throw new UnsupportedTextException(sprintf(
                    'The embedded font "%s" does not support character U+%04X within the current alpha Unicode text scope.',
                    $embeddedFont->postScriptName,
                    $codePoint
                ));
            }
        }

        return [self::createSegment($textRun, $font, $codePoints, $textEnds, UnicodeScript::resolve($codePoints))];
    }

    /**
     * The first font of a chain that has a character.
     *
     * @param list<FontReference> $chain
     */
    private function fontForCharacter(array $chain, int $codePoint): ?FontReference
    {
        foreach ($chain as $font) {
            if ($font->isBuiltIn()) {
                if (WinAnsiEncoding::byteForCodePoint($codePoint) !== null) {
                    return $font;
                }

                continue;
            }

            if ($this->embeddedFont($font)->glyphIdForCodePoint($codePoint) !== 0) {
                return $font;
            }
        }

        return null;
    }

    /**
     * @param list<int> $codePoints
     * @param list<int> $textEnds for each code point the offset in the text up to which it reaches
     * @param list<string> $scripts for each code point the script it is in
     */
    private function createSegment(TextRun $textRun, FontReference $font, array $codePoints, array $textEnds, array $scripts): EncodedText
    {
        if ($font->isBuiltIn()) {
            $bytes = '';

            foreach ($codePoints as $codePoint) {
                $bytes .= chr(WinAnsiEncoding::byteForCodePoint($codePoint) ?? 63);
            }

            return new EncodedText($font, $bytes, $codePoints, 1, false, null, null, null, $textEnds);
        }

        $embeddedFont = $this->embeddedFont($font);
        $bytes = '';
        $codePointsByCodeUnit = [];
        $kerning = [];
        $offsets = [];
        $allCodePoints = [];
        $unitTextEnds = [];
        $count = count($codePoints);
        // The glyphs stand for the code points in their order. A code point that no glyph shows, such as a soft
        // hyphen, is passed, and the marks of a cluster change places.
        $behind = 0;
        $consumed = 0;
        $textEnd = $textEnds[0];

        foreach (FontShaper::shape($embeddedFont->shapingFont(), $codePoints, $scripts, $textRun->language(), $textRun->features()) as $glyph) {
            foreach ($glyph->codePoints as $codePoint) {
                while ($behind < $count && $codePoints[$behind] !== $codePoint) {
                    ++$behind;
                }

                if ($behind === $count) {
                    // A mark that was passed ends where the cluster ends, and the search starts again behind the cluster.
                    $behind = $consumed;
                    continue;
                }

                $textEnd = $textEnds[$behind];
                ++$behind;
                $consumed = max($consumed, $behind);
            }

            $bytes .= pack('n', $embeddedFont->glyphIdForShapedGlyph($glyph->glyphId));
            array_push($allCodePoints, ...$glyph->codePoints);
            $codePointsByCodeUnit[] = $glyph->codePoints;
            $kerning[] = $glyph->kerning;
            $offsets[] = $glyph->offset;
            // A glyph that shows no code point of its own ends where the glyph before it ends.
            $unitTextEnds[] = $textEnd;
        }

        return new EncodedText($font, $bytes, $allCodePoints, 2, true, $codePointsByCodeUnit, $kerning, $offsets, $unitTextEnds);
    }

    /**
     * @return list<string>
     *
     * @throws UnsupportedTextException
     */
    private function characters(string $text): array
    {
        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);

        if ($characters === false) {
            throw new UnsupportedTextException('Text must be valid UTF-8.');
        }

        return $characters;
    }

    private function embeddedFont(FontReference $font): TrueTypeFontAsset
    {
        return $this->embeddedFonts[$font->key()] ??= $this->fontAssets->fontFor($font->embeddedFont());
    }

    private function fontLabel(FontReference $font): string
    {
        return $font->isBuiltIn()
            ? $font->baseFont()->value
            : $this->embeddedFont($font)->postScriptName;
    }
}
