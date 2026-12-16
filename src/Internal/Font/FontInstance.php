<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * A variable font at the location of an instance, as the rasterizer of a browser holds it: the advances of
 * the glyphs, the metrics and the outlines with the deltas of the location applied.
 *
 * The work is done when a value is first asked for; an instance that shows a few hundred glyphs of a font
 * with thousands does not have to vary all of them.
 */
final class FontInstance
{
    private const int GDEF_VERSION_WITH_STORE = 0x00010003;
    private const int FLAG_PLACED_BY_DISTANCE = 0x0002;
    private const int FLAG_USE_MY_METRICS = 0x0200;

    private int $numberOfHMetrics = 0;
    private int $hmtxOffset = 0;
    private int $numGlyphs = 0;
    private int $glyfOffset = 0;
    private int $unitsPerEm = 1000;

    /** @var list<int> */
    private array $locaOffsets = [];

    /** How much the location changes every advance, from the `HVAR` table */
    private ?EvaluatedVariationStore $advanceStore = null;
    private ?DeltaSetIndexMap $advanceIndexMap = null;

    /** How much the location changes the values the `GPOS` table positions glyphs with, from the `GDEF` table */
    private ?EvaluatedVariationStore $positioningStore = null;

    /** @var array<string, int> how much the location changes each metric of the `MVAR` table, in font units */
    private array $metricDeltas = [];

    private ?GlyphVariations $glyphVariations = null;

    /** @var array<int, int> */
    private array $advances = [];

    /** @var array<int, string> */
    private array $glyphs = [];

    private function __construct(
        private readonly OpenTypeReader $reader,
        private readonly VariationLocation $location
    ) {}

    /**
     * Null when the tables that an instance needs cannot be read; the font then stays as it is.
     */
    public static function load(OpenTypeReader $reader, VariationLocation $location, int $axisCount, int $unitsPerEm): ?self
    {
        $instance = new self($reader, $location);

        try {
            $instance->unitsPerEm = $unitsPerEm;
            $instance->readTables($axisCount);
        } catch (InvalidFontException) {
            return null;
        }

        return $instance;
    }

    public function location(): VariationLocation
    {
        return $this->location;
    }

    /**
     * The advance width of a glyph at the location in thousandths of the em, not rounded.
     */
    public function width(int $glyphId): float
    {
        return $this->advance($glyphId) * 1000 / $this->unitsPerEm;
    }

    /**
     * The value on an axis of the font at the location, in its units, as a browser limits it to the range of
     * the axis.
     */
    public function axisValue(string $tag): ?float
    {
        return $this->location->value($tag);
    }

    public function positioningStore(): ?EvaluatedVariationStore
    {
        return $this->positioningStore;
    }

    /**
     * How much the location changes a metric that the `MVAR` table varies, in font units: 0 for one it does
     * not.
     */
    public function metricDelta(string $tag): int
    {
        return $this->metricDeltas[$tag] ?? 0;
    }

    /**
     * The advance width of a glyph at the location, in font units.
     */
    public function advance(int $glyphId): int
    {
        return $this->advances[$glyphId] ??= ($this->advanceOf($glyphId, []) & 0xFFFF);
    }

    /**
     * The left side bearing of a glyph, which does not change with the location.
     */
    public function leftSideBearing(int $glyphId): int
    {
        if ($this->numberOfHMetrics === 0) {
            return 0;
        }

        $metric = $this->hmtxOffset + (min($glyphId, $this->numberOfHMetrics - 1) * 4);

        return $glyphId < $this->numberOfHMetrics
            ? $this->reader->int16($metric + 2)
            : $this->reader->int16($this->hmtxOffset + ($this->numberOfHMetrics * 4) + (($glyphId - $this->numberOfHMetrics) * 2));
    }

    /**
     * The data of a glyph at the location: its outlines or its components with the point deltas applied.
     */
    public function glyphData(int $glyphId): string
    {
        return $this->glyphs[$glyphId] ??= $this->instanceGlyph($glyphId);
    }

    /**
     * @throws InvalidFontException
     */
    private function readTables(int $axisCount): void
    {
        $reader = $this->reader;
        $table = static function (string $tag) use ($reader): array {
            return $reader->table($tag) ?? throw new InvalidFontException(sprintf('The variable font is missing its "%s" table.', $tag));
        };

        $head = $table('head');
        $hhea = $table('hhea');
        $this->numberOfHMetrics = $reader->uint16($hhea['offset'] + 34);
        $this->hmtxOffset = $table('hmtx')['offset'];
        $this->numGlyphs = $reader->uint16($table('maxp')['offset'] + 4);
        $this->glyfOffset = $table('glyf')['offset'];
        $this->readLoca($table('loca')['offset'], $reader->int16($head['offset'] + 50));
        $this->readHorizontalVariations();
        $this->readMetricVariations();
        $this->readPositioningVariations();
        $this->glyphVariations = GlyphVariations::load($reader, $this->location, $axisCount, $this->numGlyphs);
    }

    /**
     * @throws InvalidFontException
     */
    private function readLoca(int $offset, int $format): void
    {
        $count = $this->numGlyphs + 1;
        $short = $format === 0;
        $width = $short ? 2 : 4;
        $this->reader->assertRoom($offset, $count * $width);
        $offsets = [];

        // The short offsets count in pairs of bytes.
        for ($index = 0; $index < $count; $index++) {
            $entry = $offset + ($index * $width);
            $offsets[] = $short ? $this->reader->uint16($entry) * 2 : $this->reader->uint32($entry);
        }

        $this->locaOffsets = $offsets;
    }

    private function readHorizontalVariations(): void
    {
        $reader = $this->reader;
        $hvar = $reader->table('HVAR');

        if ($hvar === null) {
            return;
        }

        try {
            $offset = $hvar['offset'];
            $reader->assertRoom($offset, 12);

            if ($reader->uint32($offset) !== 0x00010000) {
                return;
            }

            $store = ItemVariationStore::load($reader, $offset + $reader->uint32($offset + 4));

            if ($store === null) {
                return;
            }

            $this->advanceStore = $store->evaluate($this->location);
            $this->advanceIndexMap = DeltaSetIndexMap::load($reader, $offset + $reader->uint32($offset + 8));
        } catch (InvalidFontException) {
            // Without a readable table the advances come from the phantom points of the glyphs.
            $this->advanceStore = null;
            $this->advanceIndexMap = null;
        }
    }

    /**
     * The deltas of the `MVAR` table, by the tag of the metric they change.
     */
    private function readMetricVariations(): void
    {
        $reader = $this->reader;
        $mvar = $reader->table('MVAR');

        if ($mvar === null) {
            return;
        }

        try {
            $offset = $mvar['offset'];
            $reader->assertRoom($offset, 12);

            if ($reader->uint16($offset) !== 1) {
                return;
            }

            $store = ItemVariationStore::load($reader, $offset + $reader->uint16($offset + 10));

            if ($store === null) {
                return;
            }

            $recordCount = $reader->uint16($offset + 8);
            $reader->assertRoom($offset + 12, $recordCount * 8);
            $evaluated = $store->evaluate($this->location);

            for ($record = 0; $record < $recordCount; $record++) {
                $recordOffset = $offset + 12 + ($record * 8);
                $outer = $reader->uint16($recordOffset + 4);
                $inner = $reader->uint16($recordOffset + 6);

                // OpenType 1.8.4: an item with both indexes set to the largest value has no variation data.
                if ($outer === 0xFFFF && $inner === 0xFFFF) {
                    continue;
                }

                $tag = $reader->tag($recordOffset);
                $this->metricDeltas[$tag] = ($this->metricDeltas[$tag] ?? 0) + $evaluated->rasterizingDelta($outer, $inner);
            }
        } catch (InvalidFontException) {
            $this->metricDeltas = [];
        }
    }

    private function readPositioningVariations(): void
    {
        $reader = $this->reader;
        $gdef = $reader->table('GDEF');

        if ($gdef === null) {
            return;
        }

        try {
            // Version 1.3 of the table added the store that the variation indexes of a GPOS table point into,
            // behind an offset of four bytes.
            if ($reader->uint32($gdef['offset']) < self::GDEF_VERSION_WITH_STORE) {
                return;
            }

            $store = ItemVariationStore::load($reader, $gdef['offset'] + $reader->uint32($gdef['offset'] + 14));
        } catch (InvalidFontException) {
            return;
        }

        if ($store !== null) {
            $this->positioningStore = $store->evaluate($this->location);
        }
    }

    /**
     * The advance width of a glyph before the location rounds it into the range of the table.
     *
     * @param list<int> $ancestorGlyphIds the composite glyphs that place this glyph and are being looked at, so that a cycle ends
     */
    private function advanceOf(int $glyphId, array $ancestorGlyphIds): int
    {
        $advance = $this->numberOfHMetrics === 0
            ? 0
            : $this->reader->uint16($this->hmtxOffset + (min($glyphId, $this->numberOfHMetrics - 1) * 4));

        if ($this->advanceStore !== null) {
            $advance += $this->advanceStore->rasterizingDelta(...($this->advanceIndexMap?->map($glyphId) ?? [0, $glyphId]));

            return $advance;
        }

        // Without an `HVAR` table the advance of a glyph moves with its phantom points.
        if ($this->glyphVariations === null || in_array($glyphId, $ancestorGlyphIds, true)) {
            return $advance;
        }

        $data = $this->rawGlyphData($glyphId);
        $glyph = $data === '' ? null : TrueTypeGlyph::parse($data);
        $composite = $glyph?->components !== null;
        $phantom = $this->phantomPoints($glyphId, $glyph, $this->unroundedAdvance($glyphId));

        if ($this->glyphVariations->hasData($glyphId)) {
            // A composite has one contour per component; a glyph without an outline has none.
            $contourEnds = match (true) {
                $composite => array_keys($glyph->components),
                $glyph === null => [],
                default => $glyph->contourEnds,
            };
            $deltas = $this->glyphVariations->pointDeltas($glyphId, $phantom[0], $phantom[1], $contourEnds);

            if ($deltas !== null) {
                // The rasterizer keeps the phantom points unrounded in 26.6 while it adds the deltas of 16.16,
                // and rounds only the advance between them.
                $last = count($phantom[0]) - 1;
                $first = ($phantom[0][$last - 3] << 6) + (($deltas[0][$last - 3] + 0x200) >> 10);
                $second = ($phantom[0][$last - 2] << 6) + (($deltas[0][$last - 2] + 0x200) >> 10);
                $advance = intdiv($second - $first + 32 & ~63, 64);
            }
        }

        if ($composite) {
            // A composite takes the advance of the last component that asks for its own to count.
            foreach ($glyph->components as $component) {
                if (($component['flags'] & self::FLAG_USE_MY_METRICS) !== 0) {
                    $advance = $this->advanceOf($component['glyphIndex'], [...$ancestorGlyphIds, $glyphId]);
                }
            }
        }

        return $advance;
    }

    /**
     * Every glyph carries four phantom points behind its own, of which the first two stand for its advance:
     * where the glyph starts and where the next one does. A composite has one point per component, which is
     * the placement of the component; each is a contour of its own, so that none moves like another. A glyph
     * without an outline has the four of them all the same, so that its advance can move.
     *
     * @return array{0: list<int>, 1: list<int>, 2: list<int>} the points in x, in y and the end of each contour
     */
    private function phantomPoints(int $glyphId, ?TrueTypeGlyph $glyph, int $advance): array
    {
        if ($glyph === null) {
            $start = -$this->leftSideBearing($glyphId);

            return [[$start, $start + $advance, 0, 0], [0, 0, 0, 0], []];
        }

        $composite = $glyph->components !== null;
        $arguments = $composite ? array_column($glyph->components, 'arguments') : $glyph->points;
        $start = $glyph->xMin() - $this->leftSideBearing($glyphId);

        return [
            [...array_column($arguments, 0), $start, $start + $advance, 0, 0],
            [...array_column($arguments, 1), 0, 0, 0, 0],
            $composite ? array_keys($glyph->components) : $glyph->contourEnds,
        ];
    }

    /**
     * The advance width of a glyph as the table `hmtx` states it, before any variation.
     */
    private function unroundedAdvance(int $glyphId): int
    {
        return $this->numberOfHMetrics === 0 ? 0 : $this->reader->uint16($this->hmtxOffset + (min($glyphId, $this->numberOfHMetrics - 1) * 4));
    }

    private function rawGlyphData(int $glyphId): string
    {
        $start = $this->locaOffsets[$glyphId] ?? 0;
        $end = $this->locaOffsets[$glyphId + 1] ?? 0;

        if ($start >= $end) {
            return '';
        }

        return $this->reader->bytes($this->glyfOffset + $start, $end - $start);
    }

    private function instanceGlyph(int $glyphId): string
    {
        $data = $this->rawGlyphData($glyphId);

        if ($data === '' || $this->glyphVariations === null || !$this->glyphVariations->hasData($glyphId)) {
            return $data;
        }

        try {
            $glyph = TrueTypeGlyph::parse($data);
            $composite = $glyph->components !== null;
            $phantom = $this->phantomPoints($glyphId, $glyph, $this->advance($glyphId));
            $deltas = $this->glyphVariations->pointDeltas(
                $glyphId,
                $phantom[0],
                $phantom[1],
                $composite ? array_keys($glyph->components) : $glyph->contourEnds
            );
        } catch (InvalidFontException) {
            return $data;
        }

        if ($deltas === null) {
            return $data;
        }

        // The deltas of the four phantom points do not change the glyph; with an `HVAR` table they are zero
        // anyway, because the advance is varied there.
        $pointCount = count($phantom[0]) - 4;

        // Without an `HVAR` table the first of the phantom points moves too, which stands for the origin of
        // the glyph: the rasterizer shifts the glyph so that the origin stays under the pen.
        $shift = $this->advanceStore === null ? -Fixed16::toInt($deltas[0][$pointCount]) : 0;
        $xs = [];
        $ys = [];

        for ($point = 0; $point < $pointCount; $point++) {
            // The rasterizer moves its points by whole font units, each delta rounded half up.
            $xs[] = $phantom[0][$point] + Fixed16::toInt($deltas[0][$point]) + $shift;
            $ys[] = $phantom[1][$point] + Fixed16::toInt($deltas[1][$point]);
        }

        if ($composite) {
            foreach ($glyph->components as $index => $component) {
                if (($component['flags'] & self::FLAG_PLACED_BY_DISTANCE) !== 0) {
                    $component['arguments'] = [$xs[$index] & 0xFFFF, $ys[$index] & 0xFFFF];
                    $glyph->components[$index] = $component;
                }
            }
        } else {
            $glyph->points = array_map(static fn (int $x, int $y): array => [$x, $y], $xs, $ys);
        }

        return $glyph->encode();
    }
}
