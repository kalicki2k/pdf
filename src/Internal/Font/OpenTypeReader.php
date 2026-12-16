<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * Reads big-endian integers at absolute positions of a font file. Every read is checked against a limit, so an
 * offset that a broken table points anywhere else fails with an exception instead of returning foreign bytes.
 */
final class OpenTypeReader
{
    public function __construct(
        private readonly string $data,
        private readonly int $limit
    ) {}

    public static function forFont(string $data): self
    {
        return new self($data, strlen($data));
    }

    /**
     * Restricts reads to one table. Offsets inside a layout table are relative to the table, so this is the limit
     * that all of its subtables are read with.
     */
    public function within(int $offset, int $length): self
    {
        return new self($this->data, min($this->limit, $offset + $length));
    }

    /**
     * @return null|array{offset:int, length:int}
     */
    public function table(string $tag): ?array
    {
        $numTables = $this->uint16(4);

        for ($index = 0; $index < $numTables; $index++) {
            $record = 12 + ($index * 16);

            if (substr($this->data, $record, 4) === $tag) {
                return ['offset' => $this->uint32($record + 8), 'length' => $this->uint32($record + 12)];
            }
        }

        return null;
    }

    public function tag(int $offset): string
    {
        return $this->bytes($offset, 4);
    }

    public function bytes(int $offset, int $length): string
    {
        $this->assertRoom($offset, $length);

        return substr($this->data, $offset, $length);
    }

    public function fits(int $offset, int $length): bool
    {
        return $offset >= 0 && $offset + $length <= $this->limit;
    }

    public function uint8(int $offset): int
    {
        $this->assertRoom($offset, 1);

        return ord($this->data[$offset]);
    }

    public function uint16(int $offset): int
    {
        $this->assertRoom($offset, 2);

        return (ord($this->data[$offset]) << 8) | ord($this->data[$offset + 1]);
    }

    public function int8(int $offset): int
    {
        $this->assertRoom($offset, 1);

        $value = ord($this->data[$offset]);

        return $value >= 0x80 ? $value - 0x100 : $value;
    }

    public function int16(int $offset): int
    {
        $value = $this->uint16($offset);

        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    public function int32(int $offset): int
    {
        $value = $this->uint32($offset);

        return $value >= 0x80000000 ? $value - 0x100000000 : $value;
    }

    public function uint24(int $offset): int
    {
        $this->assertRoom($offset, 3);

        return (ord($this->data[$offset]) << 16) | (ord($this->data[$offset + 1]) << 8) | ord($this->data[$offset + 2]);
    }

    public function uint32(int $offset): int
    {
        $this->assertRoom($offset, 4);

        return (ord($this->data[$offset]) << 24)
            | (ord($this->data[$offset + 1]) << 16)
            | (ord($this->data[$offset + 2]) << 8)
            | ord($this->data[$offset + 3]);
    }

    /**
     * Counts that drive loops must describe records that fit into the table, or a broken font could claim
     * tens of thousands of rules that are not there.
     */
    public function assertRoom(int $offset, int $length): void
    {
        if (!$this->fits($offset, $length)) {
            throw new InvalidFontException(sprintf('Font data ends unexpectedly at offset %d.', $offset + $length));
        }
    }
}
