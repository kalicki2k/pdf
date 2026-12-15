<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * Everything a font carries for shaping text: the tables that substitute and position glyphs, the glyph
 * classes they rely on, and the units the values are in. A font without any of it has no environment.
 */
final class ShapingEnvironment
{
    private ?GlyphSubstitution $substitution = null;
    private ?GlyphPositioning $positioning = null;
    private ?LegacyKernTable $legacyKern = null;
    private bool $hasKerningFeature = false;

    private function __construct(
        public readonly GlyphClasses $classes,
        public readonly int $unitsPerEm,
        public readonly bool $recognizeMarksByUnicode
    ) {}

    /**
     * The tables are read one by one, so that one which is broken is left out while the others still shape.
     * A font without any of them has no environment.
     */
    public static function load(TrueTypeFontAsset $font): ?self
    {
        $reader = OpenTypeReader::forFont($font->data);
        $head = $reader->table('head');
        $unitsPerEm = $head === null ? 0 : (self::read(static fn (): int => $reader->uint16($head['offset'] + 18)) ?? 0);

        if ($unitsPerEm <= 0) {
            return null;
        }

        $classes = GlyphClasses::load($reader);
        $substitution = self::read(static fn (): ?GlyphSubstitution => GlyphSubstitution::load($reader));
        $positioning = self::read(static fn (): ?GlyphPositioning => GlyphPositioning::load($reader));
        $legacyKern = self::read(static fn (): ?LegacyKernTable => LegacyKernTable::load($reader));

        if ($substitution === null && $positioning === null && $legacyKern === null) {
            return null;
        }

        $environment = new self($classes, $unitsPerEm, !$classes->isDefined());
        $environment->substitution = $substitution;
        $environment->positioning = $positioning;
        $environment->legacyKern = $legacyKern;

        // A legacy kern table is only a fallback for fonts that have no GPOS kerning.
        try {
            $environment->hasKerningFeature = $positioning !== null && $positioning->table()->lookupsOfFeature('kern') !== [];
        } catch (InvalidFontException) {
            $environment->hasKerningFeature = false;
        }

        return $environment;
    }

    /**
     * What reading a table gives, or null when its data turns out to be broken.
     *
     * @template T
     *
     * @param callable(): ?T $read
     *
     * @return ?T
     */
    private static function read(callable $read): mixed
    {
        try {
            return $read();
        } catch (InvalidFontException) {
            return null;
        }
    }

    public function substitution(): ?GlyphSubstitution
    {
        return $this->substitution;
    }

    public function positioning(): ?GlyphPositioning
    {
        return $this->positioning;
    }

    public function legacyKern(): ?LegacyKernTable
    {
        return $this->legacyKern !== null && !$this->hasKerningFeature ? $this->legacyKern : null;
    }

    public function dropSubstitution(): void
    {
        $this->substitution = null;
    }

    public function dropPositioning(): void
    {
        $this->positioning = null;
    }

    public function dropLegacyKern(): void
    {
        $this->legacyKern = null;
    }
}
