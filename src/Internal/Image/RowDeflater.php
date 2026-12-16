<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

use DeflateContext;
use LogicException;
use RuntimeException;

/**
 * Deflates the rows of a decoded image twice: as they are, and every row as its difference to the row above,
 * which is the filter of PNG that suits photographs. The smaller of the two streams is kept, so that an image
 * never grows by the filter. The rows of the second stream carry the filter type before each of them, as the
 * PNG predictor of a PDF reads it.
 */
final class RowDeflater
{
    /** The filter of PNG that takes the difference to the row above. */
    private const string DIFFERENCE_TO_ROW_ABOVE = "\2";

    private readonly DeflateContext $plainDeflater;
    private readonly DeflateContext $filteredDeflater;
    private string $plainData = '';
    private string $filteredData = '';
    private string $previousRow = '';

    public function __construct()
    {
        $this->plainDeflater = self::startDeflating();
        $this->filteredDeflater = self::startDeflating();
    }

    public function add(string $row): void
    {
        $this->plainData .= self::compress($this->plainDeflater, $row);
        $this->filteredData .= self::compress(
            $this->filteredDeflater,
            self::DIFFERENCE_TO_ROW_ABOVE . self::differenceToRowAbove($row, $this->previousRow)
        );
        $this->previousRow = $row;
    }

    /**
     * @return array{string, bool} the smaller stream, and whether its rows carry the filter type of the PNG predictor
     */
    public function finish(): array
    {
        $plain = $this->plainData . self::compress($this->plainDeflater, '', ZLIB_FINISH);
        $filtered = $this->filteredData . self::compress($this->filteredDeflater, '', ZLIB_FINISH);

        return strlen($filtered) < strlen($plain) ? [$filtered, true] : [$plain, false];
    }

    /**
     * The bytes of a row as the filter of PNG that takes the difference to the row above gives them: the row
     * above the first one is all zeros, and a row that equals the one above differs from it by nothing.
     */
    private static function differenceToRowAbove(string $row, string $previousRow): string
    {
        if ($previousRow === '') {
            return $row;
        }

        if ($row === $previousRow) {
            return str_repeat("\0", strlen($row));
        }

        /** @var array<int, int>|false $values */
        $values = unpack('C*', $row);

        if ($values === false) {
            throw new LogicException('Unable to unpack the bytes of an image row.');
        }

        /** @var array<int, int> $above */
        $above = unpack('C*', $previousRow);

        for ($i = 1; $i <= count($values); $i++) {
            $values[$i] = ($values[$i] - $above[$i]) & 0xFF;
        }

        return pack('C*', ...$values);
    }

    private static function startDeflating(): DeflateContext
    {
        $deflater = deflate_init(ZLIB_ENCODING_DEFLATE);

        if ($deflater === false) {
            throw new RuntimeException('Unable to start compressing decoded PNG image data.');
        }

        return $deflater;
    }

    private static function compress(DeflateContext $deflater, string $data, int $flushMode = ZLIB_NO_FLUSH): string
    {
        $compressed = @deflate_add($deflater, $data, $flushMode);

        if ($compressed === false) {
            throw new RuntimeException('Unable to compress decoded PNG image data.');
        }

        return $compressed;
    }
}
