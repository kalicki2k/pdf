<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Exception\InvalidDocumentException;

final class ToUnicodeCMapBuilder
{
    /**
     * @throws InvalidDocumentException
     */
    public function build(FontTextUsage $usage): string
    {
        $mappings = array_filter(
            $usage->codePointsByCodeUnit(),
            static fn (array $codePoints): bool => $codePoints !== []
        );

        if ($mappings === []) {
            throw new InvalidDocumentException('A used font cannot provide a ToUnicode mapping for the current text scope.');
        }

        ksort($mappings);
        $hexWidth = $usage->codeUnitByteLength() * 2;

        $cmap = "/CIDInit /ProcSet findresource begin\n";
        $cmap .= "12 dict begin\n";
        $cmap .= "begincmap\n";
        $cmap .= "/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n";
        $cmap .= "/CMapName /Adobe-Identity-UCS def\n";
        $cmap .= "/CMapType 2 def\n";
        $cmap .= "1 begincodespacerange\n";
        $cmap .= sprintf(
            "<%0{$hexWidth}X> <%0{$hexWidth}X>\n",
            array_key_first($mappings),
            array_key_last($mappings)
        );
        $cmap .= "endcodespacerange\n";

        foreach (array_chunk($mappings, 100, true) as $chunk) {
            $cmap .= sprintf("%d beginbfchar\n", count($chunk));

            foreach ($chunk as $codeUnit => $codePoints) {
                // A glyph can stand for several characters, such as a ligature, whose UTF-16 sequences are joined.
                $cmap .= sprintf(
                    "<%0{$hexWidth}X> <%s>\n",
                    $codeUnit,
                    implode('', array_map($this->unicodeHex(...), $codePoints))
                );
            }

            $cmap .= "endbfchar\n";
        }

        $cmap .= "endcmap\n";
        $cmap .= "CMapName currentdict /CMap defineresource pop\n";
        $cmap .= "end\n";
        $cmap .= "end\n";

        return $cmap;
    }

    private function unicodeHex(int $codePoint): string
    {
        if ($codePoint <= 0xFFFF) {
            return sprintf('%04X', $codePoint);
        }

        $value = $codePoint - 0x10000;
        $high = 0xD800 + (($value >> 10) & 0x3FF);
        $low = 0xDC00 + ($value & 0x3FF);

        return sprintf('%04X%04X', $high, $low);
    }
}
