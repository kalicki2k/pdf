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

    /**
     * The sample rows of an image XObject, as a reader of the PDF puts them together from its dictionary.
     *
     * @param array{dictionary: string, data: string} $image
     */
    public static function rows(array $image): string
    {
        $inflated = self::inflate($image['data']);
        $dictionary = $image['dictionary'];

        if (preg_match('~/DecodeParms << /Predictor 15 /Colors (\d+) /BitsPerComponent (\d+) /Columns (\d+) >>~', $dictionary, $match) !== 1) {
            return $inflated;
        }

        $rowBytes = max(1, intdiv((int) $match[3] * (int) $match[1] * (int) $match[2], 8));

        return self::unpredict($inflated, $rowBytes);
    }

    /**
     * The sample rows of a stream with the PNG predictor, put together from the filter type every row carries.
     *
     * @param int<1, max> $rowBytes the bytes of one row without its filter type
     */
    public static function unpredict(string $inflated, int $rowBytes): string
    {
        $rows = '';
        $previousRow = str_repeat("\0", $rowBytes);

        foreach (str_split($inflated, $rowBytes + 1) as $row) {
            $bytes = substr($row, 1);

            if ($row[0] === "\2") {
                /** @var array<int, int> $values */
                $values = unpack('C*', $bytes);
                /** @var array<int, int> $above */
                $above = unpack('C*', $previousRow);

                for ($i = 1; $i <= count($values); $i++) {
                    $values[$i] = ($values[$i] + $above[$i]) & 0xFF;
                }

                $bytes = pack('C*', ...$values);
            } elseif ($row[0] !== "\0") {
                throw new RuntimeException('A row of the image stream carries a filter type the PDF does not ask for.');
            }

            $rows .= $bytes;
            $previousRow = $bytes;
        }

        return $rows;
    }
}
