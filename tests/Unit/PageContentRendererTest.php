<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Internal\Document\DocumentDefinitionBuilder;
use Kalle\Pdf\Internal\Text\TextEncoder;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\Writer\PageContentRenderer;
use Kalle\Pdf\Internal\Writer\PageResourcePlanner;
use Kalle\Pdf\Internal\Writer\ResourceRegistry;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\Tests\Support\OpenTypeLayoutFixture as Layout;
use Kalle\Pdf\Tests\Support\TestFont as Font;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class PageContentRendererTest extends TestCase
{
    protected function tearDown(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }

    public function testRendererBuildsContentStreamFromSemanticOperationData(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Value \\ (test)', 50, 780);
        $page->drawLine(50, 770, 150, 770, 1.5);
        $page->drawRect(50, 700, 120, 40, 2.0);
        $page->drawImage($this->jpegFixturePath(), 50, 600, 120, 60);
        $definition = (new DocumentDefinitionBuilder())->build($document);

        $resources = new ResourceRegistry();
        (new PageResourcePlanner($definition->imageAssets()))->plan($definition->pages()[0], $resources);

        $contentStream = (new PageContentRenderer())->render($definition->pages()[0], $resources);

        self::assertStringContainsString("BT\n/F1 12 Tf\n50 780 Td\n(Value \\\\ \\(test\\)) Tj\nET", $contentStream);
        self::assertStringContainsString("q\n1.5 w\n50 770 m\n150 770 l\nS\nQ", $contentStream);
        self::assertStringContainsString("q\n2 w\n50 700 120 40 re\nS\nQ", $contentStream);
        self::assertStringContainsString("q\n120 0 0 60 50 600 cm\n/Im1 Do\nQ", $contentStream);
    }

    public function testRendererBuildsColoredTextAndRectanglePaintOperatorsFromSemanticData(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Alert', 50, 780, 12.0, TextOptions::withColor(Color::rgb(255, 0, 0)));
        $page->drawLine(50, 760, 150, 760, 1.5, LineStyle::withColor(Color::rgb(0, 128, 255)));
        $page->drawRect(50, 700, 120, 40, 2.0, RectangleStyle::strokeAndFill(
            Color::rgb(255, 255, 0),
            Color::rgb(0, 0, 255)
        ));
        $definition = (new DocumentDefinitionBuilder())->build($document);

        $resources = new ResourceRegistry();
        (new PageResourcePlanner($definition->imageAssets()))->plan($definition->pages()[0], $resources);

        $contentStream = (new PageContentRenderer())->render($definition->pages()[0], $resources);

        self::assertStringContainsString("q\n1 0 0 rg\nBT\n/F1 12 Tf\n50 780 Td\n(Alert) Tj\nET\nQ", $contentStream);
        self::assertStringContainsString("q\n1.5 w\n0 0.5 1 RG\n50 760 m\n150 760 l\nS\nQ", $contentStream);
        self::assertStringContainsString("q\n2 w\n0 0 1 RG\n1 1 0 rg\n50 700 120 40 re\nB\nQ", $contentStream);
    }

    public function testRendererDrawsNothingForEmptyText(): void
    {
        $document = new Document();
        $document->addPage()->drawText('', 50, 780, 12.0, TextOptions::withColor(Color::rgb(255, 0, 0))->andUnderline());

        self::assertSame('', $this->render($document));
    }

    public function testRendererDrawsAnUnderlineFromTheHelveticaMetrics(): void
    {
        $document = new Document();
        $document->addPage()->drawText('Hi', 50, 780, 12.0, TextOptions::withUnderline());

        // Underline position -100 and thickness 50 per 1000 units: 1.2 below the baseline, 0.6 thick.
        self::assertSame("BT\n/F1 12 Tf\n50 780 Td\n(Hi) Tj\nET\n50 778.8 11.33 0.6 re\nf\n", $this->render($document));
    }

    public function testRendererDrawsAStrikethroughCenteredOnTheXHeight(): void
    {
        $document = new Document();
        $document->addPage()->drawText('Hi', 50, 780, 12.0, TextOptions::withStrikethrough());

        // Strikeout position 262 per 1000 units centers a 0.6 thick bar on 782.844.
        self::assertSame("BT\n/F1 12 Tf\n50 780 Td\n(Hi) Tj\nET\n50 782.84 11.33 0.6 re\nf\n", $this->render($document));
    }

    public function testRendererDrawsBothDecorationsInTheTextColorInsideTheSavedState(): void
    {
        $document = new Document();
        $document->addPage()->drawText('Hi', 50, 780, 12.0, TextOptions::withColor(Color::rgb(255, 0, 0))->andUnderline()->andStrikethrough());

        self::assertSame(
            "q\n1 0 0 rg\nBT\n/F1 12 Tf\n50 780 Td\n(Hi) Tj\nET\n"
            . "50 778.8 11.33 0.6 re\nf\n50 782.84 11.33 0.6 re\nf\nQ\n",
            $this->render($document)
        );
    }

    public function testRendererSetsCharacterSpacingInsideASavedGraphicsState(): void
    {
        $document = new Document();
        $document->addPage()->drawText('Hi', 50, 780, 12.0, TextOptions::withCharacterSpacing(0.2));
        $document->addPage()->drawText('Hi', 50, 780, 12.0, TextOptions::withColor(Color::rgb(255, 0, 0))->andCharacterSpacing(0.2));

        self::assertSame(
            "q\n0.2 Tc\nBT\n/F1 12 Tf\n50 780 Td\n(Hi) Tj\nET\nQ\n",
            $this->render($document, 0)
        );
        self::assertSame(
            "q\n1 0 0 rg\n0.2 Tc\nBT\n/F1 12 Tf\n50 780 Td\n(Hi) Tj\nET\nQ\n",
            $this->render($document, 1)
        );
    }

    public function testDecorationSpansTheSpacedWidthOfTheText(): void
    {
        $document = new Document();
        $document->addPage()->drawText('Hi', 50, 780, 12.0, TextOptions::withCharacterSpacing(0.2)->andUnderline());

        self::assertStringContainsString("50 778.8 11.53 0.6 re\nf\n", $this->render($document));
    }

    public function testRendererDrawsDecorationsFromEmbeddedFontMetrics(): void
    {
        $vertical = ['ascent' => 800, 'descent' => -200, 'lineGap' => 0, 'capHeight' => 700, 'xHeight' => 500,
            'strikeoutPosition' => 300, 'strikeoutThickness' => 20, 'underlinePosition' => -180, 'underlineThickness' => 40];
        $document = new Document();
        $font = $document->registerFont(TrueTypeFixture::write('decorated', [0x41 => 1], [500, 600], 1000, [4], $vertical));
        $document->addPage()->drawText('A', 50, 780, 12.0, TextOptions::withFont($font)->andUnderline()->andStrikethrough());

        // The 600 wide glyph measures 7.2 at 12 points.
        self::assertSame(
            "BT\n/F1 12 Tf\n50 780 Td\n<0001> Tj\nET\n50 777.84 7.2 0.48 re\nf\n50 783.48 7.2 0.24 re\nf\n",
            $this->render($document)
        );
    }

    public function testRendererSwitchesFontsMidLineForFallbackCharacters(): void
    {
        $document = new Document();
        $document->registerFallbackFont(__DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf');
        $document->addPage()->drawText('AŁB', 50, 780, 12.0, TextOptions::withUnderline());

        // 'Ł' is glyph 259 in Noto Mono; the underline spans both fonts: 667 + 600 + 667 per 1000 units.
        self::assertSame(
            "BT\n/F1 12 Tf\n50 780 Td\n(A) Tj\n/F2 12 Tf\n<0103> Tj\n/F1 12 Tf\n(B) Tj\nET\n50 778.8 23.21 0.6 re\nf\n",
            $this->render($document)
        );
    }

    public function testRendererMovesThePenByTheKerningOfAnEmbeddedFont(): void
    {
        $kerning = Font::kerning([[Font::A, Font::B, -100]]);
        $document = new Document();
        $font = $document->registerFont(Font::write(['GPOS' => Font::positioning(['kern' => ['pair' => $kerning]])]));
        $page = $document->addPage();
        $page->drawText('AB', 50, 780, 12.0, TextOptions::withFont($font));
        $page->drawText('AC', 50, 760, 12.0, TextOptions::withFont($font));

        // The kerning takes 100 from the advance of A. A text array moves the pen by it, in thousandths of the
        // font size, which it subtracts from the pen position. A pair without kerning shows as plain text.
        self::assertSame(
            "BT\n/F1 12 Tf\n50 780 Td\n[<0001> 100 <0002>] TJ\nET\nBT\n/F1 12 Tf\n50 760 Td\n<00010003> Tj\nET\n",
            $this->render($document)
        );
    }

    public function testRendererShiftsAPlacedGlyphAndReturnsThePenAfterIt(): void
    {
        // The pair tightens A by 100 and shifts B 40 to the right.
        $pairs = Layout::pairPosition(Layout::coverage([Font::A]), 0x0004, 0x0001, [[[Font::B, [-100], [40]]]]);
        $document = new Document();
        $font = $document->registerFont(Font::write(['GPOS' => Font::positioning(['kern' => ['pair' => ['type' => 2, 'subtables' => [$pairs]]]])]));
        $document->addPage()->drawText('ABA', 50, 780, 12.0, TextOptions::withFont($font));

        // B starts where its advance would put it, tightened by 60; the pen returns by the 40 of the shift, so
        // that the A behind it follows the advances alone.
        self::assertSame("BT\n/F1 12 Tf\n50 780 Td\n[<0001> 60 <0002> 40 <0001>] TJ\nET\n", $this->render($document));
    }

    private function render(Document $document, int $pageIndex = 0): string
    {
        $definition = (new DocumentDefinitionBuilder())->build($document);
        $resources = new ResourceRegistry();
        $textEncoder = new TextEncoder($definition->fontAssets());

        (new PageResourcePlanner($definition->imageAssets(), $textEncoder))->plan($definition->pages()[$pageIndex], $resources);

        return (new PageContentRenderer($textEncoder, new TextMeasurer($definition->fontAssets())))
            ->render($definition->pages()[$pageIndex], $resources);
    }

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }
}
