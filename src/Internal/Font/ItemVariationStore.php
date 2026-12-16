<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * An item variation store: the regions of the variation space in which deltas apply, and the delta sets
 * themselves. A delta set is one row per item, with one delta per region it takes part in.
 *
 * @see https://learn.microsoft.com/en-us/typography/opentype/spec/otvarcommonformats#item-variation-store
 */
final class ItemVariationStore
{
    private const int WORD_COUNT_MASK = 0x7FFF;
    private const int FLAG_LONG_WORDS = 0x8000;

    private int $regionListOffset = 0;
    private int $axisCount = 0;
    private int $dataSetCount = 0;

    /** @var list<list<int>> for each region the start, peak and end coordinate of each of its axes, as 2.14 */
    private array $regions = [];

    /** @var array<int, array{itemCount:int, wordCount:int, longWords:bool, regionIndexes:list<int>, deltas:int}> */
    private array $dataSets = [];

    private function __construct(
        private readonly OpenTypeReader $reader,
        private readonly int $offset
    ) {}

    /**
     * Null when the font has no store at the offset or its data is broken. A store whose data is broken counts
     * as absent, as it does to the engines of a browser: none of its deltas applies.
     */
    public static function load(OpenTypeReader $reader, int $offset): ?self
    {
        if ($offset <= 0) {
            return null;
        }

        try {
            $reader->assertRoom($offset, 8);

            if ($reader->uint16($offset) !== 1) {
                return null;
            }

            $store = new self($reader, $offset);
            $store->regionListOffset = $offset + $reader->uint32($offset + 2);
            $store->dataSetCount = $reader->uint16($offset + 6);
            $reader->assertRoom($offset + 8, $store->dataSetCount * 4);
            $store->readRegions();

            for ($outer = 0; $outer < $store->dataSetCount; $outer++) {
                $store->readDataSet($outer);
            }
        } catch (InvalidFontException) {
            return null;
        }

        return $store;
    }

    /**
     * How much the location moves the values of this store.
     */
    public function evaluate(VariationLocation $location): EvaluatedVariationStore
    {
        return new EvaluatedVariationStore($this, $location);
    }

    public function reader(): OpenTypeReader
    {
        return $this->reader;
    }

    /**
     * @return list<list<int>>
     */
    public function regions(): array
    {
        return $this->regions;
    }

    private function readRegions(): void
    {
        $reader = $this->reader;
        $base = $this->regionListOffset;

        $this->axisCount = $reader->uint16($base);
        $regionCount = $reader->uint16($base + 2);
        $reader->assertRoom($base + 4, $regionCount * $this->axisCount * 6);

        for ($region = 0, $cursor = $base + 4; $region < $regionCount; $region++) {
            $axes = [];

            for ($axis = 0; $axis < $this->axisCount; $axis++, $cursor += 6) {
                $axes[] = $reader->int16($cursor);
                $axes[] = $reader->int16($cursor + 2);
                $axes[] = $reader->int16($cursor + 4);
            }

            $this->regions[] = $axes;
        }
    }

    /**
     * Reads the header of a delta set and checks that all of its rows are in the table.
     *
     * @throws InvalidFontException
     */
    private function readDataSet(int $outer): void
    {
        $reader = $this->reader;
        $dataSet = $this->offset + $reader->uint32($this->offset + 8 + ($outer * 4));

        $reader->assertRoom($dataSet, 6);

        $itemCount = $reader->uint16($dataSet);
        $wordCountField = $reader->uint16($dataSet + 2);
        $regionIndexCount = $reader->uint16($dataSet + 4);
        $wordCount = $wordCountField & self::WORD_COUNT_MASK;
        $longWords = ($wordCountField & self::FLAG_LONG_WORDS) !== 0;

        // The words come first in a row, then one delta per further region; both must fit.
        if ($wordCount > $regionIndexCount || $regionIndexCount > 0xFFF8) {
            throw new InvalidFontException('An item variation data set claims more word deltas than regions.');
        }

        $regionIndexes = [];

        for ($position = 0; $position < $regionIndexCount; $position++) {
            // A region the store does not have takes no part; its scalar stays zero.
            $regionIndexes[] = $reader->uint16($dataSet + 6 + ($position * 2));
        }

        // A word delta takes two bytes, or four as a long word, and a small delta one.
        $rowLength = ($wordCount + $regionIndexCount) * ($longWords ? 2 : 1);
        $deltas = $dataSet + 6 + ($regionIndexCount * 2);

        $reader->assertRoom($deltas, $itemCount * $rowLength);

        $this->dataSets[$outer] = [
            'itemCount' => $itemCount,
            'wordCount' => $wordCount,
            'longWords' => $longWords,
            'regionIndexes' => $regionIndexes,
            'deltas' => $deltas,
        ];
    }

    /**
     * @return null|array{itemCount:int, wordCount:int, longWords:bool, regionIndexes:list<int>, deltas:int}
     */
    public function dataSet(int $outer): ?array
    {
        return $this->dataSets[$outer] ?? null;
    }
}
