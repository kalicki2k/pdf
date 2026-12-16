<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * A glyph of the `glyf` table taken apart: the points of its outlines, or the glyphs it is built from. It is
 * put back together with other points, which is what an instance of a variable font needs.
 */
final class TrueTypeGlyph
{
    private const int FLAG_ON_CURVE = 0x01;
    private const int FLAG_X_SHORT = 0x02;
    private const int FLAG_Y_SHORT = 0x04;
    private const int FLAG_REPEAT = 0x08;
    private const int FLAG_X_SAME_OR_POSITIVE = 0x10;
    private const int FLAG_Y_SAME_OR_POSITIVE = 0x20;

    private const int FLAG_WORD_ARGUMENTS = 0x0001;
    private const int FLAG_PLACED_BY_DISTANCE = 0x0002;
    private const int FLAG_MORE_COMPONENTS = 0x0020;
    private const int FLAG_HAS_INSTRUCTIONS = 0x0100;

    /** @var list<array{0:int, 1:int}> the points of the outlines, x and y in font units */
    public array $points = [];

    /** @var list<bool> for each point whether it lies on the outline */
    public array $onCurve = [];

    /** @var list<int> the index of the last point of each contour */
    public array $contourEnds = [];

    public string $instructions = '';

    /**
     * The glyphs a composite glyph is built from: the flags of the component, the glyph it places, its two
     * arguments, which are a distance in font units or else the indexes of two points, and the bytes of its
     * scaling.
     *
     * @var null|list<array{flags:int, glyphIndex:int, arguments:array{0:int, 1:int}, scaling:string}> null for a glyph with outlines of its own
     */
    public ?array $components = null;

    private string $header = '';

    /**
     * @throws InvalidFontException when the glyph cannot be taken apart
     */
    public static function parse(string $data): self
    {
        $glyph = new self();
        $reader = new OpenTypeReader($data, strlen($data));
        $numberOfContours = $reader->int16(0);
        $glyph->header = substr($data, 0, 10);

        if ($numberOfContours >= 0) {
            $glyph->readOutlines($reader, $numberOfContours);

            return $glyph;
        }

        // Behind the header follow the components up to the instructions.
        $components = [];
        $cursor = 10;

        do {
            $record = $cursor;
            $flags = $reader->uint16($record);
            $words = ($flags & self::FLAG_WORD_ARGUMENTS) !== 0;
            $arguments = $words
                ? [$reader->int16($record + 4), $reader->int16($record + 6)]
                : [$reader->int8($record + 4), $reader->int8($record + 5)];
            $cursor += $words ? 8 : 6;
            $scalingLength = match (true) {
                ($flags & 0x0008) !== 0 => 2,
                ($flags & 0x0040) !== 0 => 4,
                ($flags & 0x0080) !== 0 => 8,
                default => 0,
            };
            $components[] = [
                'flags' => $flags,
                'glyphIndex' => $reader->uint16($record + 2),
                'arguments' => $arguments,
                'scaling' => $reader->bytes($cursor, $scalingLength),
            ];
            $cursor += $scalingLength;
        } while (($flags & self::FLAG_MORE_COMPONENTS) !== 0);

        $glyph->components = $components;

        if (($flags & self::FLAG_HAS_INSTRUCTIONS) !== 0) {
            $glyph->instructions = $reader->bytes($cursor + 2, $reader->uint16($cursor));
        }

        return $glyph;
    }

    /**
     * The left edge of the glyph as its header states it.
     */
    public function xMin(): int
    {
        return self::int16OfHeader($this->header, 2);
    }

    private static function int16OfHeader(string $header, int $offset): int
    {
        $value = unpack('n', substr($header, $offset, 2));

        $field = $value === false ? null : ($value[1] ?? null);

        if (!is_int($field)) {
            throw new InvalidFontException('The header of a glyph cannot be read.');
        }

        return $field >= 0x8000 ? $field - 0x10000 : $field;
    }

    public function encode(): string
    {
        if ($this->components !== null) {
            return $this->header . $this->encodeComponents($this->components);
        }

        // The header states the bounds of the outline as it is now.
        $xs = array_column($this->points, 0);
        $ys = array_column($this->points, 1);
        $xMin = $xs === [] ? 0 : min($xs);
        $yMin = $ys === [] ? 0 : min($ys);
        $xMax = $xs === [] ? 0 : max($xs);
        $yMax = $ys === [] ? 0 : max($ys);

        $contours = '';

        foreach ($this->contourEnds as $end) {
            $contours .= pack('n', $end);
        }

        return pack('n*', count($this->contourEnds), $xMin & 0xFFFF, $yMin & 0xFFFF, $xMax & 0xFFFF, $yMax & 0xFFFF)
            . $contours
            . pack('n', strlen($this->instructions))
            . $this->instructions
            . $this->encodeCoordinates();
    }

    /**
     * @throws InvalidFontException
     */
    private function readOutlines(OpenTypeReader $reader, int $numberOfContours): void
    {
        $reader->assertRoom(10, ($numberOfContours * 2) + 2);

        for ($contour = 0; $contour < $numberOfContours; $contour++) {
            $this->contourEnds[] = $reader->uint16(10 + ($contour * 2));
        }

        $pointCount = ($this->contourEnds[$numberOfContours - 1] ?? -1) + 1;
        $cursor = 10 + ($numberOfContours * 2);
        $instructionLength = $reader->uint16($cursor);
        $this->instructions = $reader->bytes($cursor + 2, $instructionLength);
        $cursor += 2 + $instructionLength;
        $flags = [];

        while (count($flags) < $pointCount) {
            $flag = $reader->uint8($cursor++);
            $flags[] = $flag;

            if (($flag & self::FLAG_REPEAT) !== 0) {
                $flags = [...$flags, ...array_fill(0, $reader->uint8($cursor++), $flag)];
            }
        }

        $x = 0;
        $y = 0;
        $xs = [];

        foreach ($flags as $flag) {
            if (($flag & self::FLAG_X_SHORT) !== 0) {
                $distance = $reader->uint8($cursor++);
                $x += ($flag & self::FLAG_X_SAME_OR_POSITIVE) !== 0 ? $distance : -$distance;
            } elseif (($flag & self::FLAG_X_SAME_OR_POSITIVE) === 0) {
                $x += $reader->int16($cursor);
                $cursor += 2;
            }

            $xs[] = $x;
        }

        foreach ($flags as $index => $flag) {
            if (($flag & self::FLAG_Y_SHORT) !== 0) {
                $distance = $reader->uint8($cursor++);
                $y += ($flag & self::FLAG_Y_SAME_OR_POSITIVE) !== 0 ? $distance : -$distance;
            } elseif (($flag & self::FLAG_Y_SAME_OR_POSITIVE) === 0) {
                $y += $reader->int16($cursor);
                $cursor += 2;
            }

            $this->points[] = [$xs[$index], $y];
            $this->onCurve[] = ($flag & self::FLAG_ON_CURVE) !== 0;
        }
    }

    private function encodeCoordinates(): string
    {
        $flags = '';
        $xBytes = '';
        $yBytes = '';
        $previousX = 0;
        $previousY = 0;
        /** @var list<int> $runs */
        $runs = [];

        foreach ($this->points as $index => [$x, $y]) {
            $flag = $this->onCurve[$index] ? self::FLAG_ON_CURVE : 0;
            $flag |= self::encodeDistance($x - $previousX, $xBytes, self::FLAG_X_SHORT, self::FLAG_X_SAME_OR_POSITIVE);
            $flag |= self::encodeDistance($y - $previousY, $yBytes, self::FLAG_Y_SHORT, self::FLAG_Y_SAME_OR_POSITIVE);
            $runs[] = $flag;
            $previousX = $x;
            $previousY = $y;
        }

        // A flag that repeats is written once, with the number of its repetitions behind it.
        for ($index = 0, $count = count($runs); $index < $count; $index++) {
            $flag = $runs[$index];
            $repeat = 0;

            while ($index + 1 < $count && $runs[$index + 1] === $flag && $repeat < 255) {
                $repeat++;
                $index++;
            }

            $flags .= chr(($repeat > 0 ? $flag | self::FLAG_REPEAT : $flag) & 0xFF);

            if ($repeat > 0) {
                $flags .= chr($repeat & 0xFF);
            }
        }

        return $flags . $xBytes . $yBytes;
    }

    private static function encodeDistance(int $distance, string &$bytes, int $shortFlag, int $sameFlag): int
    {
        if ($distance === 0) {
            return $sameFlag;
        }

        if (abs($distance) <= 255) {
            $bytes .= chr(abs($distance) & 0xFF);

            return $shortFlag | ($distance > 0 ? $sameFlag : 0);
        }

        $bytes .= pack('n', $distance & 0xFFFF);

        return 0;
    }

    /**
     * @param list<array{flags:int, glyphIndex:int, arguments:array{int, int}, scaling:string}> $components
     */
    private function encodeComponents(array $components): string
    {
        $body = '';
        $last = count($components) - 1;

        foreach ($components as $index => $component) {
            $flags = $component['flags'];
            // A component placed by points keeps its form; one placed by a distance gets 16-bit arguments,
            // which make room for the distance of any instance.
            $words = ($flags & self::FLAG_PLACED_BY_DISTANCE) === 0
                ? ($flags & self::FLAG_WORD_ARGUMENTS) !== 0
                : true;
            $isLast = $index === $last;
            $flags &= ~(self::FLAG_WORD_ARGUMENTS | self::FLAG_MORE_COMPONENTS | self::FLAG_HAS_INSTRUCTIONS);
            $flags |= ($words ? self::FLAG_WORD_ARGUMENTS : 0)
                | ($isLast ? 0 : self::FLAG_MORE_COMPONENTS)
                | ($isLast && $this->instructions !== '' ? self::FLAG_HAS_INSTRUCTIONS : 0);
            [$first, $second] = $component['arguments'];

            $body .= pack('n', $flags)
                . pack('n', $component['glyphIndex'])
                . ($words ? pack('nn', $first & 0xFFFF, $second & 0xFFFF) : pack('CC', $first & 0xFF, $second & 0xFF))
                . $component['scaling'];
        }

        return $body . ($this->instructions === '' ? '' : pack('n', strlen($this->instructions)) . $this->instructions);
    }
}
