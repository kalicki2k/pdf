<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\InvalidDocumentException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageNumberOptions;
use Kalle\Pdf\PageNumberRegion;
use Kalle\Pdf\PageSelection;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableCell;
use Kalle\Pdf\TableColumn;
use Kalle\Pdf\TableFlowPlan;
use Kalle\Pdf\TableRow;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextFlowPlan;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class PageNumberingTest extends TestCase
{
    public function testPageNumberRegionRejectsInvalidWidthClearly(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Page number region width must be a positive finite number in PDF points.');

        PageNumberRegion::of(40, 30, 0.0, TextAlignment::Center);
    }

    public function testPageNumberOptionsRejectInvalidStartingNumberClearly(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Page numbers must start at 1 or greater.');

        PageNumberOptions::startingAt(0);
    }

    public function testPageSelectionRejectsInvalidRangeClearly(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Page selection end must be greater than or equal to the start page.');

        PageSelection::between(3, 2);
    }

    public function testNumberPagesRejectsDocumentsWithoutPages(): void
    {
        $this->expectException(InvalidDocumentException::class);
        $this->expectExceptionMessage('A document must contain at least one page before pages can be numbered.');

        (new Document())->numberPages(PageNumberRegion::of(40, 30, 100, TextAlignment::Center));
    }

    public function testNumberPagesNumbersSinglePageDocument(): void
    {
        $document = new Document();
        $document->addPage();

        $result = $document->numberPages(
            PageNumberRegion::of(40, 30, 100, TextAlignment::Left),
            PageNumberOptions::startingAt(1)->withPrefix('Page ')
        );
        $output = $document->output();

        self::assertSame(1, $result->pagesNumbered());
        self::assertSame(1, $result->firstNumber());
        self::assertSame(1, $result->lastNumber());
        self::assertStringContainsString("40 30 Td\n(Page 1) Tj", $output);
    }

    public function testNumberPagesNumbersMultiPageDocument(): void
    {
        $document = new Document();
        $document->addPage();
        $document->addPage();
        $document->addPage();

        $result = $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Left),
            PageNumberOptions::startingAt(5)->withPrefix('Page ')
        );
        $output = $document->output();

        self::assertSame(3, $result->pagesNumbered());
        self::assertSame(5, $result->firstNumber());
        self::assertSame(7, $result->lastNumber());
        self::assertSame(1, substr_count($output, '(Page 5) Tj'));
        self::assertSame(1, substr_count($output, '(Page 6) Tj'));
        self::assertSame(1, substr_count($output, '(Page 7) Tj'));
    }

    public function testNumberPagesCanNumberOnlyFromAGivenPageOnward(): void
    {
        $document = new Document();
        $document->addPage();
        $document->addPage();
        $document->addPage();

        $result = $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Left),
            PageNumberOptions::startingAt(1)
                ->withPrefix('Page ')
                ->forSelection(PageSelection::from(2))
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesNumbered());
        self::assertSame(1, $result->firstNumber());
        self::assertSame(2, $result->lastNumber());
        self::assertSame(0, substr_count($output, '(Page 3) Tj'));
        self::assertSame(1, substr_count($output, '(Page 1) Tj'));
        self::assertSame(1, substr_count($output, '(Page 2) Tj'));
    }

    public function testNumberPagesCanNumberOnlyAnExplicitPageRange(): void
    {
        $document = new Document();
        $document->addPage();
        $document->addPage();
        $document->addPage();
        $document->addPage();

        $result = $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Left),
            PageNumberOptions::startingAt(10)
                ->withPrefix('Page ')
                ->forSelection(PageSelection::between(2, 3))
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesNumbered());
        self::assertSame(10, $result->firstNumber());
        self::assertSame(11, $result->lastNumber());
        self::assertSame(1, substr_count($output, '(Page 10) Tj'));
        self::assertSame(1, substr_count($output, '(Page 11) Tj'));
        self::assertSame(0, substr_count($output, '(Page 12) Tj'));
    }

    public function testNumberPagesCanSkipTheFirstPageInAMultiPageDocument(): void
    {
        $document = new Document();
        $document->addPage();
        $document->addPage();
        $document->addPage();

        $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Center),
            PageNumberOptions::startingAt(1)
                ->withPrefix('Page ')
                ->forSelection(PageSelection::from(2))
        );
        $output = $document->output();

        self::assertSame(0, substr_count($output, '(Page 3) Tj'));
        self::assertSame(1, substr_count($output, '(Page 1) Tj'));
        self::assertSame(1, substr_count($output, '(Page 2) Tj'));
    }

    public function testNumberPagesSupportsCenterAndRightAlignment(): void
    {
        $centerDocument = new Document();
        $centerDocument->addPage();
        $centerRegion = PageNumberRegion::of(40, 30, 120, TextAlignment::Center);
        $centerOptions = PageNumberOptions::startingAt(8)->withPrefix('Page ');

        $centerDocument->numberPages($centerRegion, $centerOptions);
        $centerOutput = $centerDocument->output();
        $centerX = 40 + (($centerRegion->width() - $centerDocument->measureTextWidth('Page 8', 12.0)) / 2);

        self::assertStringContainsString(
            $this->pdfNumber($centerX) . " 30 Td\n(Page 8) Tj",
            $centerOutput
        );

        $rightDocument = new Document();
        $rightDocument->addPage();
        $rightRegion = PageNumberRegion::of(40, 30, 120, TextAlignment::Right);
        $rightOptions = PageNumberOptions::startingAt(8)->withPrefix('Page ');

        $rightDocument->numberPages($rightRegion, $rightOptions);
        $rightOutput = $rightDocument->output();
        $rightX = 40 + ($rightRegion->width() - $rightDocument->measureTextWidth('Page 8', 12.0));

        self::assertStringContainsString(
            $this->pdfNumber($rightX) . " 30 Td\n(Page 8) Tj",
            $rightOutput
        );
    }

    public function testNumberPagesWorksAfterFlowCreatedContinuationPages(): void
    {
        $document = new Document();
        $startPage = $document->addPage();
        $document->flowTextBlock(
            'Alpha Beta Gamma Delta',
            $startPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 28.8),
                continuation: FlowRegion::of(50, 780, 45, 28.8)
            )
        );

        $result = $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Center),
            PageNumberOptions::startingAt(1)->withPrefix('Page ')
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesNumbered());
        self::assertSame(1, substr_count($output, '(Page 1) Tj'));
        self::assertSame(1, substr_count($output, '(Page 2) Tj'));
    }

    public function testNumberPagesWorksAfterTableFlowCreatedContinuationPages(): void
    {
        $document = new Document();
        $startPage = $document->addPage();
        $document->flowTable(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(
                    TableRow::of(TableCell::text('Alpha')),
                    TableRow::of(TableCell::text('Beta'))
                ),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 100, 26.4),
                continuation: FlowRegion::of(50, 780, 100, 26.4)
            )
        );

        $result = $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Center),
            PageNumberOptions::startingAt(1)->withPrefix('Page ')
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesNumbered());
        self::assertSame(1, substr_count($output, '(Page 1) Tj'));
        self::assertSame(1, substr_count($output, '(Page 2) Tj'));
    }

    public function testNumberPagesWorksTogetherWithDefaultPageTemplates(): void
    {
        $document = (new Document())->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawText('Header', 50, 810, 12.0);
                $page->drawLine(50, 804, 120, 804, 1.0, LineStyle::withColor(Color::rgb(0, 0, 255)));
            }
        });
        $document->addPage();
        $document->addPage();

        $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Right),
            PageNumberOptions::startingAt(10)->withPrefix('No. ')
        );
        $output = $document->output();

        self::assertSame(2, substr_count($output, '(Header) Tj'));
        self::assertSame(1, substr_count($output, '(No. 10) Tj'));
        self::assertSame(1, substr_count($output, '(No. 11) Tj'));
    }

    public function testNumberPagesSupportsEmbeddedFontsAndColoredText(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $document->addPage();

        $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Center),
            PageNumberOptions::startingAt(3)
                ->withPrefix('Page Ł ')
                ->withFontSize(11.0)
                ->withTextOptions(TextOptions::withFont($font)->andColor(Color::rgb(90, 90, 90)))
        );
        $output = $document->output();

        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertStringContainsString("q\n0.35 0.35 0.35 rg\nBT\n/F1 11 Tf", $output);
        self::assertMatchesRegularExpression('/\/F1 11 Tf\n[0-9.]+ 30 Td\n<[0-9A-F]+> Tj/', $output);
    }

    public function testNumberPagesSupportsEagerCurrentOfTotalFormatting(): void
    {
        $document = new Document();
        $document->addPage();
        $document->addPage();
        $document->addPage();

        $document->numberPages(
            PageNumberRegion::of(40, 30, 180, TextAlignment::Right),
            PageNumberOptions::startingAt(1)
                ->withPrefix('Page ')
                ->withCurrentOfTotal(' of ')
                ->forSelection(PageSelection::between(2, 3))
        );
        $output = $document->output();

        self::assertSame(1, substr_count($output, '(Page 1 of 2) Tj'));
        self::assertSame(1, substr_count($output, '(Page 2 of 2) Tj'));
        self::assertSame(0, substr_count($output, '(Page 3 of 2) Tj'));
    }

    public function testNumberPagesDoesNotAutomaticallyNumberPagesAddedLater(): void
    {
        $document = new Document();
        $document->addPage();
        $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Left),
            PageNumberOptions::startingAt(1)->withPrefix('Page ')
        );
        $document->addPage();

        $output = $document->output();

        self::assertSame(1, substr_count($output, '(Page 1) Tj'));
        self::assertSame(0, substr_count($output, '(Page 2) Tj'));
    }

    public function testNumberPagesIsDeterministicForIdenticalInput(): void
    {
        $firstDocument = new Document();
        $firstDocument->addPage();
        $firstDocument->addPage();
        $firstDocument->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Center),
            PageNumberOptions::startingAt(1)->withPrefix('Page ')
        );

        $secondDocument = new Document();
        $secondDocument->addPage();
        $secondDocument->addPage();
        $secondDocument->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Center),
            PageNumberOptions::startingAt(1)->withPrefix('Page ')
        );

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    public function testNumberPagesRejectsCrossDocumentFontHandlesClearly(): void
    {
        $firstDocument = new Document();
        $foreignFont = $firstDocument->registerFont($this->ttfFixturePath());
        $secondDocument = new Document();
        $secondDocument->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided font was registered on a different document.');

        $secondDocument->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Left),
            PageNumberOptions::startingAt(1)->withTextOptions(TextOptions::withFont($foreignFont))
        );
    }

    public function testNumberPagesRejectsSelectionsThatMatchNoExistingPages(): void
    {
        $document = new Document();
        $document->addPage();
        $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided page selection does not match any existing pages in this document.');

        $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Left),
            PageNumberOptions::startingAt(1)->forSelection(PageSelection::from(3))
        );
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }

    private function pdfNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
