<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Support;

use RuntimeException;

final class PdfImageStreams
{
    /** @return list<array{dictionary: string, data: string}> the image XObjects in output order, still compressed */
    public static function extract(string $pdf): array
    {
        preg_match_all(
            '/<< (?<dictionary>[^\n]*?\/Subtype \/Image.*?)>>\nstream\n(?<data>.*?)\nendstream/s',
            $pdf,
            $matches,
            PREG_SET_ORDER
        );

        return array_map(
            static fn (array $match): array => ['dictionary' => $match['dictionary'], 'data' => $match['data']],
            $matches
        );
    }

    public static function inflate(string $data): string
    {
        $inflated = gzuncompress($data);

        if ($inflated === false) {
            throw new RuntimeException('The PDF image stream is not zlib-compressed.');
        }

        return $inflated;
    }
}
