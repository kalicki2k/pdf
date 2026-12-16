<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Closure;

/**
 * The glyphs of one text run while lookups are applied to them. Every item starts as one character and keeps
 * the code points it stands for, which is what a ligature glyph takes over from its components.
 */
final class GlyphRun
{
    /**
     * How far lookups may nest, as in other shaping engines, and how many nested applications one run allows
     * at least and per glyph, so that a font whose lookups apply each other cannot run endlessly.
     */
    public const int MAX_NESTING_DEPTH = 64;
    public const int MIN_NESTED_APPLICATIONS = 16384;
    public const int NESTED_APPLICATIONS_PER_GLYPH = 64;

    private const int FLAG_IGNORE_BASE_GLYPHS = 0x0002;
    private const int FLAG_IGNORE_LIGATURES = 0x0004;
    private const int FLAG_IGNORE_MARKS = 0x0008;
    private const int FLAG_USE_MARK_FILTERING_SET = 0x0010;

    /** @var list<array{glyph:int, codePoints:list<int>, class:int, advance:float, offset:float}> */
    public array $items = [];

    /** @var list<array{0:int,1:?int}> the flags of the lookups that the current one is applied from */
    private array $outerFlags = [];

    private int $flags = 0;
    private ?int $markFilteringSet = null;
    private int $nestedApplicationsLeft = self::MIN_NESTED_APPLICATIONS;

    /**
     * @param null|Closure(int): bool $isMark whether a character is a combining mark, for a font that defines
     *                                              no glyph classes; null when the classes are all there is
     */
    public function __construct(
        private readonly GlyphClasses $classes,
        private readonly int $lastGlyphId,
        private readonly ?Closure $isMark
    ) {}

    /**
     * Lookups match glyphs with the flags of the lookup that is being applied.
     *
     * @param array{type:int, flag:int, markFilteringSet:?int, subtables:list<int>} $lookup
     */
    public function useLookup(array $lookup): void
    {
        $this->flags = $lookup['flag'];
        $this->markFilteringSet = $lookup['markFilteringSet'];
    }

    public function count(): int
    {
        return count($this->items);
    }

    /**
     * Lets what follows ignore marks, as the kerning of the legacy `kern` table does.
     */
    public function ignoreMarks(): void
    {
        $this->flags = self::FLAG_IGNORE_MARKS;
        $this->markFilteringSet = null;
    }

    /**
     * Allows nested applications for a run of its current length.
     */
    public function allowNestedApplications(): void
    {
        $this->nestedApplicationsLeft = max(self::MIN_NESTED_APPLICATIONS, $this->count() * self::NESTED_APPLICATIONS_PER_GLYPH);
    }

    public function glyphAt(int $index): int
    {
        return $this->items[$index]['glyph'];
    }

    public function isKnownGlyph(int $glyphId): bool
    {
        return $glyphId > 0 && $glyphId <= $this->lastGlyphId;
    }

    /**
     * The class of a glyph as the font defines it. A font without glyph classes gets its marks from the
     * characters they stand for.
     */
    private function classify(int $glyphId, ?int $character): int
    {
        $class = $this->classes->classOf($glyphId);

        if ($class === 0 && $this->isMark !== null && $character !== null && ($this->isMark)($character)) {
            return GlyphClasses::MARK;
        }

        return $class;
    }

    /**
     * @param list<int> $codePoints
     * @param null|int $character the character that is shown, which is not among the code points when a
     *                            decomposed character was composed again or when the part carries none
     *
     * @return array{glyph:int, codePoints:list<int>, class:int, advance:float, offset:float}
     */
    public function item(int $glyphId, array $codePoints, ?int $character = null): array
    {
        return [
            'glyph' => $glyphId,
            'codePoints' => $codePoints,
            'class' => $this->classify($glyphId, $character ?? ($codePoints[0] ?? null)),
            'advance' => 0.0,
            'offset' => 0.0,
        ];
    }

    /**
     * An item for a glyph that a substitution made out of the glyph at $index. Without glyph classes, a mark
     * that is made out of a mark stays a mark.
     *
     * @param list<int> $codePoints
     *
     * @return array{glyph:int, codePoints:list<int>, class:int, advance:float, offset:float}
     */
    public function derivedItem(int $index, int $glyphId, array $codePoints): array
    {
        $item = $this->item($glyphId, $codePoints, $codePoints[0] ?? $this->items[$index]['codePoints'][0] ?? null);

        if ($item['class'] === 0 && $this->items[$index]['class'] === GlyphClasses::MARK) {
            $item['class'] = GlyphClasses::MARK;
        }

        return $item;
    }

    /**
     * Adds a horizontal adjustment in font units: the advance changes where the next glyph starts, the
     * placement shifts this glyph alone.
     */
    public function move(int $index, float|int $placement, float|int $advance): void
    {
        $item = $this->items[$index];
        $item['offset'] += $placement;
        $item['advance'] += $advance;
        $this->items[$index] = $item;
    }

    /**
     * @param null|list<int> $codePoints
     */
    public function replace(int $index, int $glyphId, ?array $codePoints = null): void
    {
        $this->items[$index] = $this->derivedItem($index, $glyphId, $codePoints ?? $this->items[$index]['codePoints']);
    }

    /**
     * A lookup that another one applies matches with its own flags; the flags of the outer lookup return
     * when it is done. Returns false when the lookups nest too deeply or have applied each other too often,
     * in which case the lookup is not applied.
     *
     * @param array{type:int, flag:int, markFilteringSet:?int, subtables:list<int>} $lookup
     */
    public function enterNestedLookup(array $lookup): bool
    {
        if (count($this->outerFlags) >= self::MAX_NESTING_DEPTH || $this->nestedApplicationsLeft <= 0) {
            return false;
        }

        --$this->nestedApplicationsLeft;
        $this->outerFlags[] = [$this->flags, $this->markFilteringSet];
        $this->useLookup($lookup);

        return true;
    }

    public function leaveNestedLookup(): void
    {
        [$this->flags, $this->markFilteringSet] = array_pop($this->outerFlags) ?? [0, null];
    }

    /**
     * Whether the lookup that is being applied ignores this glyph. Ignored glyphs take no part in matching
     * and are not substituted or positioned by the lookup themselves.
     */
    public function isSkipped(int $index): bool
    {
        $class = $this->items[$index]['class'];

        if (($this->flags & self::FLAG_IGNORE_BASE_GLYPHS) !== 0 && $class === GlyphClasses::BASE) {
            return true;
        }

        if (($this->flags & self::FLAG_IGNORE_LIGATURES) !== 0 && $class === GlyphClasses::LIGATURE) {
            return true;
        }

        if ($class !== GlyphClasses::MARK) {
            return false;
        }

        if (($this->flags & self::FLAG_USE_MARK_FILTERING_SET) !== 0) {
            return !$this->classes->inMarkFilteringSet(
                $this->markFilteringSet ?? 0,
                $this->items[$index]['glyph']
            );
        }

        if (($this->flags & self::FLAG_IGNORE_MARKS) !== 0) {
            return true;
        }

        $markAttachmentType = ($this->flags >> 8) & 0xFF;

        return $markAttachmentType !== 0
            && $this->classes->markAttachmentClass($this->items[$index]['glyph']) !== $markAttachmentType;
    }

    /**
     * The next glyph that the lookup does not ignore, or null when the run ends before one is found.
     */
    public function next(int $index): ?int
    {
        $count = count($this->items);

        for ($position = $index + 1; $position < $count; $position++) {
            if (!$this->isSkipped($position)) {
                return $position;
            }
        }

        return null;
    }

    public function previous(int $index): ?int
    {
        for ($position = $index - 1; $position >= 0; $position--) {
            if (!$this->isSkipped($position)) {
                return $position;
            }
        }

        return null;
    }
}
