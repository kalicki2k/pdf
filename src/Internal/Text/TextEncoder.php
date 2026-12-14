<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Internal\Font\FontAssetCollection;
use Kalle\Pdf\Internal\Writer\PdfLiteralString;

final class TextEncoder
{
    private readonly FontAssetCollection $fontAssets;

    public function __construct(
        ?FontAssetCollection $fontAssets = null
    ) {
        $this->fontAssets = $fontAssets ?? FontAssetCollection::empty();
    }

    /**
     * @throws UnsupportedTextException
     */
    public function encode(TextRun $textRun): string
    {
        $encoded = $this->encodeBytes($textRun);

        if ($encoded->isHexEncoded()) {
            return strtoupper(bin2hex($encoded->bytes()));
        }

        return PdfLiteralString::escape($encoded->bytes());
    }

    /**
     * @throws UnsupportedTextException
     */
    public function encodeBytes(TextRun $textRun): EncodedText
    {
        if ($textRun->font()->isBuiltIn()) {
            $encoded = WinAnsiEncoding::encode($textRun->text());

            return new EncodedText($encoded->bytes(), $encoded->codePoints());
        }

        $font = $this->fontAssets->fontFor($textRun->font()->embeddedFont());
        $characters = preg_split('//u', $textRun->text(), -1, PREG_SPLIT_NO_EMPTY);

        if ($characters === false) {
            throw new UnsupportedTextException('Text must be valid UTF-8.');
        }

        $bytes = '';
        $codePoints = [];

        foreach ($characters as $character) {
            $codePoint = mb_ord($character, 'UTF-8');
            $glyphId = $font->glyphIdForCodePoint($codePoint);

            if ($glyphId === 0) {
                throw new UnsupportedTextException(sprintf(
                    'The embedded font "%s" does not support character U+%04X within the current alpha Unicode text scope.',
                    $font->postScriptName,
                    $codePoint
                ));
            }

            $bytes .= pack('n', $glyphId);
            $codePoints[] = $codePoint;
        }

        return new EncodedText($bytes, $codePoints, 2, true);
    }
}
