<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextOptionsTest extends TestCase
{
    private const string NOTO_MONO = __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';

    public function testCombinersKeepEveryOption(): void
    {
        $font = (new Document())->registerFont(self::NOTO_MONO);

        $options = TextOptions::withFont($font)
            ->andColor(Color::rgb(255, 0, 0))
            ->andUnderline()
            ->andStrikethrough()
            ->andCharacterSpacing(0.2);

        self::assertSame($font, $options->font());
        self::assertEquals(Color::rgb(255, 0, 0), $options->color());
        self::assertTrue($options->underline());
        self::assertTrue($options->strikethrough());
        self::assertSame(0.2, $options->characterSpacing());

        $defaults = TextOptions::defaults();
        self::assertNull($defaults->font());
        self::assertNull($defaults->color());
        self::assertFalse($defaults->underline());
        self::assertFalse($defaults->strikethrough());
        self::assertSame(0.0, $defaults->characterSpacing());
    }

    public function testFactoriesStartWithOnlyTheirOwnOption(): void
    {
        self::assertTrue(TextOptions::withUnderline()->underline());
        self::assertFalse(TextOptions::withUnderline()->strikethrough());
        self::assertTrue(TextOptions::withStrikethrough()->strikethrough());
        self::assertFalse(TextOptions::withStrikethrough()->underline());
        self::assertSame(0.2, TextOptions::withCharacterSpacing(0.2)->characterSpacing());
    }

    #[DataProvider('nonFiniteSpacing')]
    public function testNonFiniteCharacterSpacingIsRejected(float $spacing): void
    {
        $this->expectException(ValidationException::class);

        TextOptions::withCharacterSpacing($spacing);
    }

    #[DataProvider('nonFiniteSpacing')]
    public function testNonFiniteCharacterSpacingIsRejectedWhenCombined(float $spacing): void
    {
        $this->expectException(ValidationException::class);

        TextOptions::defaults()->andCharacterSpacing($spacing);
    }

    #[DataProvider('nonFiniteSpacing')]
    public function testTextBlockOptionsRejectNonFiniteCharacterSpacing(float $spacing): void
    {
        $this->expectException(ValidationException::class);

        new TextBlockOptions(characterSpacing: $spacing);
    }

    /**
     * @return array<string, array{0: float}>
     */
    public static function nonFiniteSpacing(): array
    {
        return ['NAN' => [NAN], 'INF' => [INF], 'negative INF' => [-INF]];
    }

    public function testTextBlockOptionsExposeTheSameTextControls(): void
    {
        $options = new TextBlockOptions(characterSpacing: 0.2, underline: true, strikethrough: true);

        self::assertSame(0.2, $options->characterSpacing());
        self::assertTrue($options->underline());
        self::assertTrue($options->strikethrough());

        $defaults = new TextBlockOptions();
        self::assertSame(0.0, $defaults->characterSpacing());
        self::assertFalse($defaults->underline());
        self::assertFalse($defaults->strikethrough());
    }
}
