<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Exception\UnsupportedTextException;

final class WinAnsiEncoding
{
    /** @var array<int, int> */
    private const BYTE_TO_CODE_POINT = [
        0x80 => 0x20AC,
        0x82 => 0x201A,
        0x83 => 0x0192,
        0x84 => 0x201E,
        0x85 => 0x2026,
        0x86 => 0x2020,
        0x87 => 0x2021,
        0x88 => 0x02C6,
        0x89 => 0x2030,
        0x8A => 0x0160,
        0x8B => 0x2039,
        0x8C => 0x0152,
        0x8E => 0x017D,
        0x91 => 0x2018,
        0x92 => 0x2019,
        0x93 => 0x201C,
        0x94 => 0x201D,
        0x95 => 0x2022,
        0x96 => 0x2013,
        0x97 => 0x2014,
        0x98 => 0x02DC,
        0x99 => 0x2122,
        0x9A => 0x0161,
        0x9B => 0x203A,
        0x9C => 0x0153,
        0x9E => 0x017E,
        0x9F => 0x0178,
    ];

    /**
     * @var array<int, int<0, 255>>|null
     */
    private static ?array $codePointToByte = null;

    /**
     * @return array<int, int>
     */
    public static function codePointsByByte(): array
    {
        $mapping = [];

        for ($byte = 0x00; $byte <= 0x7F; $byte++) {
            $mapping[$byte] = $byte;
        }

        for ($byte = 0xA0; $byte <= 0xFF; $byte++) {
            $mapping[$byte] = $byte;
        }

        foreach (self::BYTE_TO_CODE_POINT as $byte => $codePoint) {
            $mapping[$byte] = $codePoint;
        }

        return $mapping;
    }

    public static function unicodeCodePointForByte(int $byte): ?int
    {
        $mapping = self::codePointsByByte();

        return $mapping[$byte] ?? null;
    }

    /**
     * Returns the WinAnsi byte of a code point or null when the encoding has no byte for it.
     *
     * @return int<0, 255>|null
     */
    public static function byteForCodePoint(int $codePoint): ?int
    {
        if (($codePoint >= 0x00 && $codePoint <= 0x7F) || ($codePoint >= 0xA0 && $codePoint <= 0xFF)) {
            return $codePoint;
        }

        return self::codePointToByte()[$codePoint] ?? null;
    }

    /**
     * @return array<int, int<0, 255>>
     */
    private static function codePointToByte(): array
    {
        return self::$codePointToByte ??= array_flip(self::BYTE_TO_CODE_POINT);
    }

    public static function encode(string $text): EncodedText
    {
        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);

        if ($characters === false) {
            throw new UnsupportedTextException('Text must be valid UTF-8.');
        }

        $bytes = '';
        $codePoints = [];
        $textEnds = [];
        $offset = 0;

        foreach ($characters as $character) {
            $codePoint = mb_ord($character, 'UTF-8');
            $byte = self::byteForCodePoint($codePoint);

            if ($byte === null) {
                throw new UnsupportedTextException(sprintf(
                    'Text contains character U+%04X which is outside the current WinAnsi text scope.',
                    $codePoint
                ));
            }

            $bytes .= chr($byte);
            $codePoints[] = $codePoint;
            $offset += strlen($character);
            $textEnds[] = $offset;
        }

        return new EncodedText(FontReference::helvetica(), $bytes, $codePoints, 1, false, null, null, null, $textEnds);
    }
}
