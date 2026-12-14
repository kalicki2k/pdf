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
     * Empty text yields no segments.
     *
     * @return list<EncodedText>
     *
     * @throws UnsupportedTextException
     */
    public function encodeBytes(TextRun $textRun): array
    {
        try {
            return $this->encodeForFont($textRun->text(), $textRun->font());
        } catch (UnsupportedTextException) {
            // At least one character needs another font or a replacement, so the run is resolved per character.
        }

        $fallbackFonts = $this->fontAssets->fallbackFonts();
        $characters = $this->characters($textRun->text());

        if ($characters === []) {
            return [];
        }

        $chain = [$textRun->font()];

        foreach ($fallbackFonts as $fallbackFont) {
            $chain[] = FontReference::embedded($fallbackFont);
        }

        $failsOnUnsupportedText = $this->fontAssets->unsupportedTextBehavior() === UnsupportedTextBehavior::Fail;
        $replacement = null;
        $hasLookedUpReplacement = false;
        $encodedCharacters = [];

        foreach ($characters as $character) {
            $codePoint = mb_ord($character, 'UTF-8');
            $encodedCharacter = $this->encodeCharacter($chain, $codePoint);

            if ($encodedCharacter === null) {
                if ($failsOnUnsupportedText) {
                    throw new UnsupportedTextException(sprintf(
                        'Character U+%04X is not covered by font "%s" or any of the %d registered fallback fonts.',
                        $codePoint,
                        $this->fontLabel($textRun->font()),
                        count($fallbackFonts)
                    ));
                }

                if (!$hasLookedUpReplacement) {
                    $replacement = $this->encodeCharacter($chain, self::REPLACEMENT_CODE_POINT);
                    $hasLookedUpReplacement = true;
                }

                if ($replacement === null) {
                    continue;
                }

                $encodedCharacter = $replacement;
                $codePoint = self::REPLACEMENT_CODE_POINT;
            }

            $encodedCharacters[] = [$encodedCharacter[0], $encodedCharacter[1], $codePoint];
        }

        /** @var list<array{font: FontReference, bytes: string, codePoints: list<int>}> $groups */
        $groups = [];

        foreach ($encodedCharacters as [$font, $bytes, $codePoint]) {
            $lastGroup = $groups === [] ? null : $groups[count($groups) - 1];

            if ($lastGroup !== null && $lastGroup['font']->key() === $font->key()) {
                $lastGroup['bytes'] .= $bytes;
                $lastGroup['codePoints'][] = $codePoint;
                $groups[count($groups) - 1] = $lastGroup;

                continue;
            }

            $groups[] = ['font' => $font, 'bytes' => $bytes, 'codePoints' => [$codePoint]];
        }

        return array_map(
            static fn (array $group): EncodedText => self::createSegment($group['font'], $group['bytes'], $group['codePoints']),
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

        $characters = $this->characters($text);

        if ($characters === []) {
            return [];
        }

        $embeddedFont = $this->embeddedFont($font);
        $bytes = '';
        $codePoints = [];

        foreach ($characters as $character) {
            $codePoint = mb_ord($character, 'UTF-8');
            $glyphId = $embeddedFont->glyphIdForCodePoint($codePoint);

            if ($glyphId === 0) {
                throw new UnsupportedTextException(sprintf(
                    'The embedded font "%s" does not support character U+%04X within the current alpha Unicode text scope.',
                    $embeddedFont->postScriptName,
                    $codePoint
                ));
            }

            $bytes .= pack('n', $glyphId);
            $codePoints[] = $codePoint;
        }

        return [self::createSegment($font, $bytes, $codePoints)];
    }

    /**
     * @param list<FontReference> $chain
     *
     * @return array{0: FontReference, 1: string}|null
     */
    private function encodeCharacter(array $chain, int $codePoint): ?array
    {
        foreach ($chain as $font) {
            if ($font->isBuiltIn()) {
                $byte = WinAnsiEncoding::byteForCodePoint($codePoint);

                if ($byte !== null) {
                    return [$font, chr($byte)];
                }

                continue;
            }

            $glyphId = $this->embeddedFont($font)->glyphIdForCodePoint($codePoint);

            if ($glyphId !== 0) {
                return [$font, pack('n', $glyphId)];
            }
        }

        return null;
    }

    /**
     * @param list<int> $codePoints
     */
    private static function createSegment(FontReference $font, string $bytes, array $codePoints): EncodedText
    {
        return $font->isBuiltIn()
            ? new EncodedText($font, $bytes, $codePoints)
            : new EncodedText($font, $bytes, $codePoints, 2, true);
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
