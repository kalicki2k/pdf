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

final class TextBlockFragmentRenderingTest extends TestCase
{
    public function testDrawTextBlockFragmentRendersAllTextWhenEverythingFits(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTextBlockFragment('Hello fragment', 50, 780, 200, 50.0);
        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertFalse($result->hasContinuation());
        self::assertSame(1, $result->lineCount());
        self::assertEqualsWithDelta(14.4, $result->contentHeight(), 0.0001);
        self::assertEqualsWithDelta(200.0, $result->outerWidth(), 0.0001);
        self::assertEqualsWithDelta(14.4, $result->outerHeight(), 0.0001);
        self::assertStringContainsString("50 780 Td\n(Hello fragment) Tj", $output);
    }

    public function testDrawTextBlockFragmentRendersPartialTextWhenHeightIsLimited(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTextBlockFragment('Alpha Beta Gamma', 50, 780, 45, 28.8);
        $output = $document->output();

        self::assertFalse($result->isComplete());
        self::assertTrue($result->hasContinuation());
        self::assertSame(2, $result->lineCount());
        self::assertEqualsWithDelta(28.8, $result->contentHeight(), 0.0001);
        self::assertEqualsWithDelta(765.6, $result->finalBaselineY(), 0.0001);
        self::assertSame(1, $result->continuation()?->remainingLineCount());
        self::assertStringContainsString("50 780 Td\n(Alpha) Tj", $output);
        self::assertStringContainsString("50 765.6 Td\n(Beta) Tj", $output);
        self::assertStringNotContainsString('(Gamma) Tj', $output);
    }

    public function testDrawTextBlockFragmentPreservesExplicitNewlines(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTextBlockFragment("One\n\nTwo", 50, 780, 200, 28.8);
        $output = $document->output();

        self::assertSame(2, $result->lineCount());
        self::assertTrue($result->hasContinuation());
        self::assertSame(1, $result->continuation()?->remainingLineCount());
        self::assertStringContainsString("50 780 Td\n(One) Tj", $output);
        self::assertStringNotContainsString('(Two) Tj', $output);
    }

    public function testDrawTextBlockFragmentSupportsCenterAlignment(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTextBlockFragment('Center', 50, 780, 100, 20.0, new TextBlockOptions(alignment: TextAlignment::Center));

        $output = $document->output();

        self::assertStringContainsString("81.99 780 Td\n(Center) Tj", $output);
    }

    public function testDrawTextBlockFragmentSupportsRightAlignment(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTextBlockFragment('Hi', 50, 780, 40, 20.0, new TextBlockOptions(alignment: TextAlignment::Right));

        $output = $document->output();

        self::assertStringContainsString("78.67 780 Td\n(Hi) Tj", $output);
    }

    public function testDrawTextBlockFragmentSupportsEmbeddedTrueTypeFonts(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $page = $document->addPage();

        $result = $page->drawTextBlockFragment(
            'Mono text block',
            50,
            780,
            65,
            32.0,
            new TextBlockOptions(font: $font, fontSize: 12.0, lineHeight: 16.0)
        );
        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(2, $result->lineCount());
        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertMatchesRegularExpression('/50 780 Td\n<[0-9A-F]+> Tj/', $output);
        self::assertMatchesRegularExpression('/50 764 Td\n<[0-9A-F]+> Tj/', $output);
    }

    public function testDrawTextBlockFragmentSupportsPaddingBackgroundAndBorder(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTextBlockFragment(
            'Alpha Beta Gamma',
            50,
            780,
            45,
            48.8,
            new TextBlockOptions(
                padding: Padding::uniform(10.0),
                color: Color::rgb(0, 0, 255),
                boxStyle: RectangleStyle::strokeAndFill(
                    Color::rgb(255, 255, 0),
                    Color::rgb(255, 0, 0)
                )
            )
        );
        $output = $document->output();

        self::assertSame(2, $result->lineCount());
        self::assertEqualsWithDelta(48.8, $result->outerHeight(), 0.0001);
        self::assertStringContainsString("q\n1 w\n1 0 0 RG\n1 1 0 rg\n40 753.2 65 48.8 re\nB\nQ", $output);
        self::assertStringContainsString("q\n0 0 1 rg\nBT\n/F1 12 Tf\n50 780 Td\n(Alpha) Tj\nET\nQ", $output);
        self::assertStringContainsString("q\n0 0 1 rg\nBT\n/F1 12 Tf\n50 765.6 Td\n(Beta) Tj\nET\nQ", $output);
        self::assertStringNotContainsString('(Gamma) Tj', $output);
    }

    public function testContinueTextBlockFragmentRendersRemainingTextOnSecondPage(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $firstResult = $firstPage->drawTextBlockFragment('Alpha Beta Gamma', 50, 780, 45, 28.8);
        $continuation = $firstResult->continuation();
        self::assertNotNull($continuation);
        $secondPage = $document->addPage();
        $secondResult = $secondPage->continueTextBlockFragment($continuation, 50, 780, 28.8);

        $output = $document->output();

        self::assertTrue($secondResult->isComplete());
        self::assertStringContainsString('/Count 2', $output);
        self::assertStringContainsString('/Kids [ 3 0 R 5 0 R ]', $output);
        self::assertSame(1, substr_count($output, '(Gamma) Tj'));
    }

    public function testDrawTextBlockFragmentIsDeterministicForIdenticalInput(): void
    {
        $firstDocument = new Document();
        $firstPage = $firstDocument->addPage();
        $firstResult = $firstPage->drawTextBlockFragment('Alpha Beta Gamma', 50, 780, 45, 28.8);
        $firstContinuation = $firstResult->continuation();
        self::assertNotNull($firstContinuation);
        $firstDocument->addPage()->continueTextBlockFragment($firstContinuation, 50, 780, 28.8);

        $secondDocument = new Document();
        $secondPage = $secondDocument->addPage();
        $secondResult = $secondPage->drawTextBlockFragment('Alpha Beta Gamma', 50, 780, 45, 28.8);
        $secondContinuation = $secondResult->continuation();
        self::assertNotNull($secondContinuation);
        $secondDocument->addPage()->continueTextBlockFragment($secondContinuation, 50, 780, 28.8);

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    public function testDrawTextBlockFragmentReturnsFullContinuationWhenNoLineFits(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTextBlockFragment('Alpha Beta Gamma', 50, 780, 45, 10.0);
        $output = $document->output();

        self::assertSame(0, $result->lineCount());
        self::assertEqualsWithDelta(0.0, $result->contentHeight(), 0.0001);
        self::assertEqualsWithDelta(0.0, $result->outerHeight(), 0.0001);
        self::assertTrue($result->hasContinuation());
        self::assertSame(3, $result->continuation()?->remainingLineCount());
        self::assertStringNotContainsString('(Alpha) Tj', $output);
        self::assertStringNotContainsString('(Beta) Tj', $output);
        self::assertStringNotContainsString('(Gamma) Tj', $output);
    }

    public function testDrawTextBlockFragmentRejectsInvalidMaxHeightClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Text block fragment max height must be a positive finite number in PDF points.');

        $page->drawTextBlockFragment('Invalid', 50, 780, 200, 0.0);
    }

    public function testDrawTextBlockFragmentRejectsUnsupportedCharactersClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage('U+6F22');

        $page->drawTextBlockFragment('Han 漢', 50, 780, 200, 50.0);
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
