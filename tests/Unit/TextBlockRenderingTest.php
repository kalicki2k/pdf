<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use PHPUnit\Framework\TestCase;

final class TextBlockRenderingTest extends TestCase
{
    public function testDrawTextBlockRendersSingleLineAndReturnsResult(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTextBlock('Hello block', 50, 780, 200);
        $output = $document->output();

        self::assertSame(1, $result->lineCount());
        self::assertEqualsWithDelta(14.4, $result->height(), 0.0001);
        self::assertEqualsWithDelta(14.4, $result->contentHeight(), 0.0001);
        self::assertEqualsWithDelta(200.0, $result->outerWidth(), 0.0001);
        self::assertEqualsWithDelta(14.4, $result->outerHeight(), 0.0001);
        self::assertEqualsWithDelta(780.0, $result->finalBaselineY(), 0.0001);
        self::assertStringContainsString("50 780 Td\n(Hello block) Tj", $output);
    }

    public function testDrawTextBlockWrapsTextIntoMultipleLines(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTextBlock('Alpha Beta Gamma', 50, 780, 45);
        $output = $document->output();

        self::assertSame(3, $result->lineCount());
        self::assertEqualsWithDelta(43.2, $result->height(), 0.0001);
        self::assertEqualsWithDelta(751.2, $result->finalBaselineY(), 0.0001);
        self::assertStringContainsString("50 780 Td\n(Alpha) Tj", $output);
        self::assertStringContainsString("50 765.6 Td\n(Beta) Tj", $output);
        self::assertStringContainsString("50 751.2 Td\n(Gamma) Tj", $output);
    }

    public function testDrawTextBlockPreservesExplicitNewlinesWithoutRenderingEmptyTextOperators(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTextBlock("One\n\nTwo", 50, 780, 200);
        $output = $document->output();

        self::assertSame(3, $result->lineCount());
        self::assertEqualsWithDelta(751.2, $result->finalBaselineY(), 0.0001);
        self::assertStringContainsString("50 780 Td\n(One) Tj", $output);
        self::assertStringContainsString("50 751.2 Td\n(Two) Tj", $output);
        self::assertStringNotContainsString("50 765.6 Td\n() Tj", $output);
    }

    public function testDrawTextBlockAppliesCenterAlignmentPerLine(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTextBlock('Hi', 50, 780, 40, new TextBlockOptions(alignment: TextAlignment::Center));

        $output = $document->output();

        self::assertStringContainsString("64.34 780 Td\n(Hi) Tj", $output);
    }

    public function testDrawTextBlockAppliesRightAlignmentPerLine(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTextBlock('Hi', 50, 780, 40, new TextBlockOptions(alignment: TextAlignment::Right));

        $output = $document->output();

        self::assertStringContainsString("78.67 780 Td\n(Hi) Tj", $output);
    }

    public function testDrawTextBlockSupportsEmbeddedTrueTypeFonts(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $page = $document->addPage();

        $result = $page->drawTextBlock(
            'Łódź bloki',
            50,
            780,
            65,
            new TextBlockOptions(font: $font, fontSize: 12.0, lineHeight: 16.0)
        );
        $output = $document->output();

        self::assertSame(2, $result->lineCount());
        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertMatchesRegularExpression('/50 780 Td\n<[0-9A-F]+> Tj/', $output);
        self::assertMatchesRegularExpression('/50 764 Td\n<[0-9A-F]+> Tj/', $output);
    }

    public function testDrawTextBlockSupportsUniformPaddingAndBackgroundRendering(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTextBlock(
            'Boxed',
            50,
            780,
            100,
            new TextBlockOptions(
                padding: Padding::uniform(10.0),
                boxStyle: RectangleStyle::fill(Color::rgb(255, 255, 0))
            )
        );
        $output = $document->output();

        self::assertEqualsWithDelta(100.0, $result->outerWidth() - 20.0, 0.0001);
        self::assertEqualsWithDelta(120.0, $result->outerWidth(), 0.0001);
        self::assertEqualsWithDelta(34.4, $result->outerHeight(), 0.0001);
        self::assertStringContainsString("q\n1 1 0 rg\n40 767.6 120 34.4 re\nf\nQ", $output);
        self::assertStringContainsString("50 780 Td\n(Boxed) Tj", $output);
    }

    public function testDrawTextBlockSupportsExplicitPerSidePaddingAndBorderRendering(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTextBlock(
            'Bordered',
            50,
            780,
            100,
            new TextBlockOptions(
                padding: Padding::of(4.0, 6.0, 8.0, 10.0),
                boxStyle: RectangleStyle::stroke(Color::rgb(255, 0, 0))
            )
        );
        $output = $document->output();

        self::assertEqualsWithDelta(116.0, $result->outerWidth(), 0.0001);
        self::assertEqualsWithDelta(26.4, $result->outerHeight(), 0.0001);
        self::assertStringContainsString("q\n1 w\n1 0 0 RG\n40 769.6 116 26.4 re\nS\nQ", $output);
    }

    public function testDrawTextBlockSupportsBackgroundAndBorderTogether(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTextBlock(
            'Combo',
            50,
            780,
            100,
            new TextBlockOptions(
                padding: Padding::symmetric(6.0, 8.0),
                boxStyle: RectangleStyle::strokeAndFill(
                    Color::rgb(0, 255, 0),
                    Color::rgb(255, 0, 0)
                )
            )
        );
        $output = $document->output();

        self::assertStringContainsString("q\n1 w\n1 0 0 RG\n0 1 0 rg\n42 771.6 116 26.4 re\nB\nQ", $output);
    }

    public function testDrawTextBlockAppliesConfiguredTextColorToRenderedLines(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTextBlock('Red block', 50, 780, 200, new TextBlockOptions(color: Color::rgb(255, 0, 0)));

        $output = $document->output();

        self::assertStringContainsString("q\n1 0 0 rg\nBT\n/F1 12 Tf\n50 780 Td\n(Red block) Tj\nET\nQ", $output);
    }

    public function testDrawTextBlockKeepsWrappingBasedOnContentWidthWhenPaddingIsPresent(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTextBlock(
            'Alpha Beta Gamma',
            50,
            780,
            45,
            new TextBlockOptions(
                padding: Padding::uniform(10.0),
                boxStyle: RectangleStyle::stroke()
            )
        );
        $output = $document->output();

        self::assertStringContainsString("40 738.8 65 63.2 re\nS", $output);
        self::assertStringContainsString("50 780 Td\n(Alpha) Tj", $output);
        self::assertStringContainsString("50 765.6 Td\n(Beta) Tj", $output);
        self::assertStringContainsString("50 751.2 Td\n(Gamma) Tj", $output);
    }

    public function testDrawTextBlockCombinesBoxStylingWithTextColorAndAlignment(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTextBlock(
            'Hi',
            50,
            780,
            40,
            new TextBlockOptions(
                alignment: TextAlignment::Center,
                color: Color::rgb(0, 0, 255),
                padding: Padding::uniform(10.0),
                boxStyle: RectangleStyle::fill(Color::rgb(255, 255, 0))
            )
        );
        $output = $document->output();

        $rectPosition = strpos($output, "40 767.6 60 34.4 re\nf");
        $textPosition = strpos($output, "q\n0 0 1 rg\nBT\n/F1 12 Tf\n64.34 780 Td\n(Hi) Tj\nET\nQ");

        self::assertNotFalse($rectPosition);
        self::assertNotFalse($textPosition);
        self::assertLessThan($textPosition, $rectPosition);
    }

    public function testDrawTextBlockIsDeterministicForIdenticalInput(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTextBlock('Repeatable block rendering', 50, 780, 90);

        self::assertSame($document->output(), $document->output());
    }

    public function testDrawTextBlockWithoutBoxStylingRemainsVisuallyUnchangedEvenWithZeroPadding(): void
    {
        $baselineDocument = new Document();
        $baselineDocument->addPage()->drawTextBlock('Same output', 50, 780, 120);

        $zeroPaddingDocument = new Document();
        $zeroPaddingDocument->addPage()->drawTextBlock(
            'Same output',
            50,
            780,
            120,
            new TextBlockOptions(padding: Padding::zero())
        );

        self::assertSame($baselineDocument->output(), $zeroPaddingDocument->output());
    }

    public function testDrawTextBlockRejectsUnsupportedCharactersClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage('U+6F22');

        $page->drawTextBlock('Han 漢', 50, 780, 200);
    }

    public function testDrawTextBlockRejectsInvalidWidthClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Text block width must be a positive finite number in PDF points.');

        $page->drawTextBlock('Invalid', 50, 780, 0.0);
    }

    public function testDrawTextBlockRejectsInvalidLineHeightClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Line height must be a positive finite number in PDF points.');

        $page->drawTextBlock('Invalid', 50, 780, 200, new TextBlockOptions(lineHeight: 0.0));
    }

    public function testDrawTextBlockRejectsInvalidPaddingClearly(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Padding must be a non-negative finite number in PDF points.');

        Padding::uniform(-5.0);
    }

    public function testDrawTextBlockRejectsFontsFromDifferentDocuments(): void
    {
        $firstDocument = new Document();
        $secondDocument = new Document();
        $foreignFont = $firstDocument->registerFont($this->ttfFixturePath());
        $page = $secondDocument->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided font was registered on a different document.');

        $page->drawTextBlock('Cross document block', 50, 780, 200, new TextBlockOptions(font: $foreignFont));
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
