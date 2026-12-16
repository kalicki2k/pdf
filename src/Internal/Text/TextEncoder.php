<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Internal\Font\FontAssetCollection;
use Kalle\Pdf\Internal\Font\TrueTypeFontAsset;
use Kalle\Pdf\Internal\Writer\PdfLiteralString;
use Kalle\Pdf\UnsupportedTextBehavior;
use LogicException;

final class TextEncoder
{
    private const int REPLACEMENT_CODE_POINT = 0xFFFD;

    private readonly FontAssetCollection $fontAssets;

    /** @var array<string, TrueTypeFontAsset> */
    private array $embeddedFonts = [];

    public function __construct(
        ?FontAssetCollection $fontAssets = null
    ) {
        $this->fontAssets = $fontAssets ?? FontAssetCollection::empty();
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
     * Splits a run into consecutive single-font segments. Every character is taken from the first font that
     * covers it: the selected font first, then the document fallback fonts in their registered order.
     * The glyphs of a segment are shaped, so ligatures and kerning apply within it. Empty text yields no segments.
     *
     * @return list<EncodedText>
     *
     * @throws UnsupportedTextException
     */
    public function encodeBytes(TextRun $textRun): array
    {
        try {
            // A text of characters that show no glyph alone, such as soft hyphens, yields no segment.
            return array_values(array_filter(
                $this->encodeForFont($textRun->text(), $textRun->font()),
                static fn (EncodedText $segment): bool => $segment->bytes() !== ''
            ));
        } catch (UnsupportedTextException) {
            // At least one character needs another font or a replacement, so the run is resolved per character.
        }

        $fallbackFonts = $this->fontAssets->fallbackFonts();
        $charactersOfText = $this->characters($textRun->text());
        $codePoints = [];
        $textEnds = [];
        $offset = 0;

        foreach ($charactersOfText as $character) {
            $codePoints[] = mb_ord($character, 'UTF-8');
            $offset += strlen($character);
            $textEnds[] = $offset;
        }

        if ($codePoints === []) {
            return [];
        }

        $chain = [$textRun->font()];

        foreach ($fallbackFonts as $fallbackFont) {
            $chain[] = FontReference::embedded($fallbackFont);
        }

        $failsOnUnsupportedText = $this->fontAssets->unsupportedTextBehavior() === UnsupportedTextBehavior::Fail;
        $replacement = null;
        $hasLookedUpReplacement = false;

        // The text is normalised for its own font first: characters that it shows decomposed go with their
        // parts to the font that has them.
        $textFont = $textRun->font();
        $characters = $textFont->isBuiltIn()
            ? array_map(static fn (int $codePoint): array => ['character' => $codePoint, 'codePoints' => [$codePoint]], $codePoints)
            : FontShaper::characters($this->embeddedFont($textFont), $codePoints);
        $encodedCharacters = [];
        // A character ends where the last code point it stands for ends. The characters stand for the code
        // points of the text in their order; characters that show no glyph lie between them, and the marks
        // of a cluster change places.
        $count = count($codePoints);
        $behind = 0;
        $consumed = 0;

        foreach ($characters as $character) {
            // A part that carries no code points of its own ends where the character before it ends.
            $textEnd = $textEnds[max($consumed - 1, 0)];

            foreach ($character['codePoints'] as $codePoint) {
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

            $font = $this->fontForCharacter($chain, $character['character']);

            if ($font === null) {
                $codePoint = $character['character'];

                if ($failsOnUnsupportedText) {
                    throw new UnsupportedTextException(sprintf(
                        'Character U+%04X is not covered by font "%s" or any of the %d registered fallback fonts.',
                        $codePoint,
                        $this->fontLabel($textRun->font()),
                        count($fallbackFonts)
                    ));
                }

                if (!$hasLookedUpReplacement) {
                    $replacement = $this->fontForCharacter($chain, self::REPLACEMENT_CODE_POINT);
                    $hasLookedUpReplacement = true;
                }

                if ($replacement === null) {
                    continue;
                }

                $font = $replacement;
                $character['codePoints'] = [self::REPLACEMENT_CODE_POINT];
            }

            $encodedCharacters[] = [$font, $character['codePoints'], array_fill(0, count($character['codePoints']), $textEnd)];
        }

        /** @var list<array{font: FontReference, codePoints: list<int>, textEnds: list<int>}> $groups */
        $groups = [];

        foreach ($encodedCharacters as [$font, $points, $ends]) {
            $lastGroup = $groups === [] ? null : $groups[count($groups) - 1];

            if ($lastGroup !== null && $lastGroup['font']->key() === $font->key()) {
                array_push($lastGroup['codePoints'], ...$points);
                array_push($lastGroup['textEnds'], ...$ends);
                $groups[count($groups) - 1] = $lastGroup;

                continue;
            }

            $groups[] = ['font' => $font, 'codePoints' => $points, 'textEnds' => $ends];
        }

        return array_map(
            fn (array $group): EncodedText => $this->createSegment($group['font'], $group['codePoints'], $group['textEnds']),
            $groups
        );
    }

    /**
     * @return list<EncodedText>
     *
     * @throws UnsupportedTextException
     */
    private function encodeForFont(string $text, FontReference $font): array
    {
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

        return [self::createSegment($font, $codePoints, $textEnds)];
    }

    /**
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
     */
    private function createSegment(FontReference $font, array $codePoints, array $textEnds): EncodedText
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

        foreach (FontShaper::shape($embeddedFont->shapingFont(), $codePoints) as $glyph) {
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
