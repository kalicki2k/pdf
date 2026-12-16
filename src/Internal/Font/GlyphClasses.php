<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * The glyph classes of a font from its GDEF table: 1 base, 2 ligature, 3 mark, 4 component. Glyphs that the
 * font does not classify are in class 0.
 */
final class GlyphClasses
{
    public const int BASE = 1;
    public const int LIGATURE = 2;
    public const int MARK = 3;
    public const int COMPONENT = 4;

    /** @var array<int, int> */
    private array $classesById = [];
    /** @var array<int, int> */
    private array $markAttachmentClassesById = [];
    /** @var array<int, array<int, bool>> whether a glyph lies in a mark filtering set, by set and glyph */
    private array $markFilteringSets = [];

    private function __construct(
        private readonly ?OpenTypeReader $reader,
        private readonly ?int $classDefinitionOffset,
        private readonly ?int $markAttachmentClassDefinitionOffset,
        private readonly ?int $markGlyphSetsOffset,
    ) {}

    /**
     * A font without a usable GDEF table yields classes that are all 0.
     */
    public static function load(OpenTypeReader $fontReader): self
    {
        $table = $fontReader->table('GDEF');

        if ($table === null) {
            return new self(null, null, null, null);
        }

        $reader = $fontReader->within($table['offset'], $table['length']);

        try {
            // Version 1.2 added the mark attachment classes and the mark filtering sets.
            $minorVersion = $reader->uint32($table['offset']) & 0xFFFF;
            $classDefinition = $reader->uint16($table['offset'] + 4);
            $markAttachmentClasses = $minorVersion >= 2 ? $reader->uint16($table['offset'] + 10) : 0;
            $markGlyphSets = $minorVersion >= 2 ? $reader->uint16($table['offset'] + 12) : 0;
        } catch (InvalidFontException) {
            return new self(null, null, null, null);
        }

        return new self(
            $reader,
            $classDefinition === 0 ? null : $table['offset'] + $classDefinition,
            $markAttachmentClasses === 0 ? null : $table['offset'] + $markAttachmentClasses,
            $markGlyphSets === 0 ? null : $table['offset'] + $markGlyphSets,
        );
    }

    /**
     * A font that classifies its glyphs is taken at its word. Otherwise marks are recognized by their
     * Unicode category, because lookups that skip marks still need to know which glyphs are marks.
     */
    public function isDefined(): bool
    {
        return $this->classDefinitionOffset !== null;
    }

    public function classOf(int $glyphId): int
    {
        if ($this->reader === null || $this->classDefinitionOffset === null) {
            return 0;
        }

        return $this->classesById[$glyphId] ??= ClassDefinitionTable::classOf(
            $this->reader,
            $this->classDefinitionOffset,
            $glyphId
        );
    }

    public function markAttachmentClass(int $glyphId): int
    {
        if ($this->reader === null || $this->markAttachmentClassDefinitionOffset === null) {
            return 0;
        }

        return $this->markAttachmentClassesById[$glyphId] ??= ClassDefinitionTable::classOf(
            $this->reader,
            $this->markAttachmentClassDefinitionOffset,
            $glyphId
        );
    }

    public function inMarkFilteringSet(int $setIndex, int $glyphId): bool
    {
        if ($this->reader === null || $this->markGlyphSetsOffset === null) {
            return false;
        }

        try {
            if ($setIndex >= $this->reader->uint16($this->markGlyphSetsOffset + 2)) {
                return false;
            }

            // The coverage offsets of the sets are 32 bits wide.
            $coverage = $this->markGlyphSetsOffset
                + $this->reader->uint32($this->markGlyphSetsOffset + 4 + ($setIndex * 4));
        } catch (InvalidFontException) {
            return false;
        }

        return $this->markFilteringSets[$setIndex][$glyphId] ??= CoverageTable::indexOf($this->reader, $coverage, $glyphId) !== null;
    }
}
