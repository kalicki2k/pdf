<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\InvalidDocumentException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Exception\WriteFailure;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\PageTemplate;
use PHPUnit\Framework\TestCase;

final class DocumentTest extends TestCase
{
    public function testOutputCreatesDeterministicMinimalPdfWithOneBlankPage(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $firstOutput = $document->output();
        $secondOutput = $document->output();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame(1, $document->pageCount());
        self::assertSame($firstOutput, $secondOutput);
        self::assertStringStartsWith('%PDF-', $firstOutput);
        self::assertStringContainsString('xref', $firstOutput);
        self::assertStringContainsString('trailer', $firstOutput);
        self::assertStringContainsString('/Type /Catalog', $firstOutput);
        self::assertStringContainsString('/Type /Pages', $firstOutput);
        self::assertStringContainsString('/Count 1', $firstOutput);
        self::assertStringContainsString('/MediaBox [0 0 595.28 841.89]', $firstOutput);
        self::assertStringContainsString('<< /Length 0 >>', $firstOutput);
        self::assertStringContainsString('/Contents 4 0 R', $firstOutput);
        self::assertSame(1, preg_match_all('/\/Type \/Page\b/', $firstOutput, $matches));
        self::assertStringEndsWith('%%EOF', $firstOutput);
    }

    public function testOutputSupportsTwoPagesAndCorrectKidsReferences(): void
    {
        $document = new Document();
        $document->addPage();
        $document->addPage();

        $output = $document->output();

        self::assertSame(2, $document->pageCount());
        self::assertStringContainsString('/Count 2', $output);
        self::assertStringContainsString('/Kids [ 3 0 R 5 0 R ]', $output);
        self::assertSame(2, preg_match_all('/\/Type \/Page\b/', $output, $matches));
        self::assertStringContainsString('/Contents 4 0 R', $output);
        self::assertStringContainsString('/Contents 6 0 R', $output);
    }

    public function testOutputSerializesCustomPageSizesPerPage(): void
    {
        $document = new Document();
        $defaultPage = $document->addPage(PageSize::A4());
        $customPage = $document->addPage(new PageSize(300.0, 500.0));

        $output = $document->output();

        self::assertSame(595.28, $defaultPage->size()->width());
        self::assertSame(841.89, $defaultPage->size()->height());
        self::assertSame(300.0, $customPage->size()->width());
        self::assertSame(500.0, $customPage->size()->height());
        self::assertStringContainsString('/MediaBox [0 0 595.28 841.89]', $output);
        self::assertStringContainsString('/MediaBox [0 0 300 500]', $output);
    }

    public function testInsertPageBeforeFirstPageUsesReferenceSizeAndOrder(): void
    {
        $document = new Document();
        $firstPage = $document->addPage(new PageSize(300.0, 500.0));
        $secondPage = $document->addPage(PageSize::A4());

        $insertedPage = $document->insertPageBefore($firstPage);

        self::assertSame(3, $document->pageCount());
        self::assertSame([$insertedPage, $firstPage, $secondPage], $document->pages());
        self::assertSame(300.0, $insertedPage->size()->width());
        self::assertSame(500.0, $insertedPage->size()->height());
    }

    public function testInsertPageAfterMiddlePageSupportsCustomSize(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $middlePage = $document->addPage();
        $lastPage = $document->addPage();

        $insertedPage = $document->insertPageAfter($middlePage, new PageSize(320.0, 480.0));

        self::assertSame([$firstPage, $middlePage, $insertedPage, $lastPage], $document->pages());
        self::assertSame(320.0, $insertedPage->size()->width());
        self::assertSame(480.0, $insertedPage->size()->height());
    }

    public function testInsertPageAfterLastPageAppendsUsingReferenceSize(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $lastPage = $document->addPage(new PageSize(320.0, 480.0));

        $insertedPage = $document->insertPageAfter($lastPage);

        self::assertSame([$firstPage, $lastPage, $insertedPage], $document->pages());
        self::assertSame(320.0, $insertedPage->size()->width());
        self::assertSame(480.0, $insertedPage->size()->height());
    }

    public function testInsertedPagesReceiveCurrentDefaultPageTemplate(): void
    {
        $document = (new Document())->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawText('Inserted header', 50, 780);
            }
        });

        $firstPage = $document->addPage();
        $middlePage = $document->insertPageBefore($firstPage);
        $lastPage = $document->insertPageAfter($firstPage);
        $output = $document->output();

        self::assertSame([$middlePage, $firstPage, $lastPage], $document->pages());
        self::assertSame(3, substr_count($output, '(Inserted header) Tj'));
    }

    public function testMovePageBeforeAnotherPagePreservesIdentityAndContent(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $thirdPage = $document->addPage();
        $firstPage->drawText('First content', 50, 780);
        $secondPage->drawText('Second content', 50, 780);
        $thirdPage->drawText('Third content', 50, 780);

        $document->movePageBefore($thirdPage, $firstPage);
        $output = $document->output();

        self::assertSame([$thirdPage, $firstPage, $secondPage], $document->pages());
        self::assertStringContainsString('(First content) Tj', $output);
        self::assertStringContainsString('(Second content) Tj', $output);
        self::assertStringContainsString('(Third content) Tj', $output);
    }

    public function testMovePageAfterAnotherPageSupportsMovingFirstPageToEnd(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $thirdPage = $document->addPage();

        $document->movePageAfter($firstPage, $thirdPage);

        self::assertSame([$secondPage, $thirdPage, $firstPage], $document->pages());
    }

    public function testMovePageBeforeAnotherPageSupportsMovingMiddlePageToFront(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $middlePage = $document->addPage();
        $lastPage = $document->addPage();

        $document->movePageBefore($middlePage, $firstPage);

        self::assertSame([$middlePage, $firstPage, $lastPage], $document->pages());
    }

    public function testInsertPageBeforeRejectsForeignReferencePageClearly(): void
    {
        $document = new Document();
        $foreignPage = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided reference page does not belong to this document.');

        $document->insertPageBefore($foreignPage);
    }

    public function testMovePageAfterRejectsForeignPagesClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $foreignPage = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided reference page does not belong to this document.');

        $document->movePageAfter($page, $foreignPage);
    }

    public function testMovePageBeforeRejectsSelfMoveClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('A page cannot be moved relative to itself.');

        $document->movePageBefore($page, $page);
    }

    public function testOutputRequiresAtLeastOnePage(): void
    {
        $this->expectException(InvalidDocumentException::class);
        $this->expectExceptionMessage('A document must contain at least one page before output can be generated.');

        (new Document())->output();
    }

    public function testOutputOmitsInfoDictionaryWhenNoMetadataIsSet(): void
    {
        $document = new Document();
        $document->addPage();

        $output = $document->output();

        self::assertStringNotContainsString('/Info ', $output);
        self::assertStringNotContainsString('/Title (', $output);
        self::assertStringNotContainsString('/Author (', $output);
    }

    public function testOutputSerializesMetadataAndReferencesInfoObject(): void
    {
        $document = (new Document())
            ->setTitle('Alpha \\ (Preview)')
            ->setAuthor('Kalle')
            ->setSubject('Metadata smoke test')
            ->setKeywords('pdf,alpha');
        $document->addPage();

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertMatchesRegularExpression('/trailer\\s*<< [^>]*\\/Info \\d+ 0 R[^>]* >>/s', $output);
        self::assertStringContainsString('/Title (Alpha \\\\ \\(Preview\\))', $output);
        self::assertStringContainsString('/Author (Kalle)', $output);
        self::assertStringContainsString('/Subject (Metadata smoke test)', $output);
        self::assertStringContainsString('/Keywords (pdf,alpha)', $output);
    }

    public function testSaveRequiresNonEmptyPath(): void
    {
        $document = new Document();
        $document->addPage();

        $this->expectException(WriteFailure::class);
        $this->expectExceptionMessage('Output path must not be empty.');

        $document->save('');
    }

    public function testSaveRejectsDirectoryTargetsClearly(): void
    {
        $document = new Document();
        $document->addPage();

        $this->expectException(WriteFailure::class);
        $this->expectExceptionMessage('Output path points to a directory');

        $document->save(sys_get_temp_dir());
    }
}
