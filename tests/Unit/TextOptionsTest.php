<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Font;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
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
            ->andCharacterSpacing(0.2)
            ->andLanguage('de-DE')
            ->andOpenTypeFeatures(['tnum' => true, 'liga' => false]);

        self::assertSame($font, $options->font());
        self::assertSame('de-DE', $options->language());
        self::assertSame(['tnum' => true, 'liga' => false], $options->features());
        self::assertSame('de-DE', $options->andUnderline()->language());
        self::assertSame(['tnum' => true, 'liga' => false], $options->andColor(Color::rgb(255, 0, 0))->features());

        $defaults = TextOptions::defaults();
        self::assertSame('', $defaults->language());
        self::assertSame([], $defaults->features());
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

    public function testTheLanguageAndTheFeaturesReplaceThoseSetBefore(): void
    {
        $options = TextOptions::defaults()->andLanguage('tr')->andOpenTypeFeatures(['tnum' => true])->andLanguage('ro')->andOpenTypeFeatures(['kern' => false]);

        self::assertSame('ro', $options->language());
        self::assertSame(['kern' => false], $options->features());
    }

    #[DataProvider('languagesThatAreNoBcp47Tag')]
    public function testALanguageMustBeABcp47Tag(string $language): void
    {
        $this->expectException(ValidationException::class);

        TextOptions::defaults()->andLanguage($language);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function languagesThatAreNoBcp47Tag(): array
    {
        return [
            'space' => ['de de'],
            'underscore' => ['de_DE'],
            'leading dash' => ['-de'],
            'trailing dash' => ['de-'],
            'double dash' => ['de--DE'],
            'umlaut' => ['\u{e4}'],
        ];
    }

    /**
     * @param array<mixed, mixed> $features
     */
    #[DataProvider('featuresThatAreNoTagWithASwitch')]
    public function testAFeatureMustBeATagOfFourPrintableCharactersSwitchedOnOrOff(array $features): void
    {
        $this->expectException(ValidationException::class);

        /** @var array<string, bool> $given the options take only this shape, which the data set breaks */
        $given = $features;

        TextOptions::defaults()->andOpenTypeFeatures($given);
    }

    /**
     * @return array<string, array{0: array<mixed, mixed>}>
     */
    public static function featuresThatAreNoTagWithASwitch(): array
    {
        return [
            'short tag' => [['tnu' => true]],
            'long tag' => [['tnums' => true]],
            'no tag' => [[true]],
            'line feed in the tag' => [["tnu\n" => true]],
            'switched with a number' => [['tnum' => 1]],
            'switched with a string' => [['tnum' => 'on']],
        ];
    }

    public function testEveryCombinerKeepsTheFallbackFonts(): void
    {
        $document = new Document();
        $first = $document->registerFont(self::NOTO_MONO);
        $second = $document->registerFont(TrueTypeFixture::write('cjk', [0x4E2D => 1], [500, 700]));

        try {
            $options = TextOptions::withFont($first)
                ->andFallbackFonts([$second, $first])
                ->andColor(Color::rgb(255, 0, 0))
                ->andUnderline()
                ->andStrikethrough()
                ->andCharacterSpacing(0.2)
                ->andLanguage('de')
                ->andOpenTypeFeatures(['tnum' => true])
                ->andFont($second);

            self::assertSame([$second, $first], $options->fallbackFonts());
            self::assertSame($second, $options->font());
            self::assertSame([], TextOptions::defaults()->fallbackFonts());
            self::assertSame([], TextOptions::withFont($first)->fallbackFonts());
            self::assertSame([], $options->andFallbackFonts([])->fallbackFonts());
        } finally {
            TrueTypeFixture::removeWrittenFiles();
        }
    }

    /**
     * @param array<mixed, mixed> $fonts
     */
    #[DataProvider('fallbackFontsThatAreNoListOfFonts')]
    public function testFallbackFontsMustBeAListOfFonts(array $fonts): void
    {
        $this->expectException(ValidationException::class);

        /** @var list<Font> $given the options take only this shape, which the data set breaks */
        $given = $fonts;

        TextOptions::defaults()->andFallbackFonts($given);
    }

    /**
     * @return array<string, array{0: array<mixed, mixed>}>
     */
    public static function fallbackFontsThatAreNoListOfFonts(): array
    {
        return [
            'by name' => [['noto' => (new Document())->registerFont(self::NOTO_MONO)]],
            'a path' => [[self::NOTO_MONO]],
            'a base font' => [['Helvetica']],
        ];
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
