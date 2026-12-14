<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\PageSize;
use PHPUnit\Framework\TestCase;

final class DocumentSaveTest extends TestCase
{
    public function testSaveWritesReadablePdfBytesToDisk(): void
    {
        $document = (new Document())
            ->setTitle('Saved document')
            ->setAuthor('kalle/pdf tests')
            ->setSubject('Save integration')
            ->setKeywords('save,metadata');
        $firstPage = $document->addPage();
        $firstPage->drawText('Saved first page', 50, 780);
        $firstPage->drawLine(50, 770, 180, 770, 1.5);
        $firstPage->drawImage(__DIR__ . '/../Fixtures/images/sample.jpg', 50, 680, 120, 60);

        $secondPage = $document->addPage(new PageSize(300.0, 500.0));
        $secondPage->drawRect(40, 360, 120, 60, 2.5);
        $secondPage->drawText('Saved second page', 40, 460, 16);
        $secondPage->drawImage(__DIR__ . '/../Fixtures/images/sample_rgb.png', 40, 240, 120, 60);

        $path = sys_get_temp_dir() . '/kalle-pdf-multi-page.pdf';

        try {
            $document->save($path);

            $writtenBytes = file_get_contents($path);

            self::assertNotFalse($writtenBytes);
            self::assertSame($document->output(), $writtenBytes);
            self::assertStringStartsWith('%PDF-', $writtenBytes);
            self::assertStringContainsString('/Count 2', $writtenBytes);
            self::assertStringContainsString('/Type /Pages', $writtenBytes);
            self::assertMatchesRegularExpression('/trailer\\s*<< [^>]*\\/Info \\d+ 0 R[^>]* >>/s', $writtenBytes);
            self::assertStringContainsString('/Title (Saved document)', $writtenBytes);
            self::assertStringContainsString('/Author (kalle/pdf tests)', $writtenBytes);
            self::assertStringContainsString('/Subject (Save integration)', $writtenBytes);
            self::assertStringContainsString('/Keywords (save,metadata)', $writtenBytes);
            self::assertStringContainsString('/MediaBox [0 0 300 500]', $writtenBytes);
            self::assertStringContainsString('(Saved first page) Tj', $writtenBytes);
            self::assertStringContainsString('(Saved second page) Tj', $writtenBytes);
            self::assertStringContainsString("50 770 m\n180 770 l\nS", $writtenBytes);
            self::assertStringContainsString("40 360 120 60 re\nS", $writtenBytes);
            self::assertStringContainsString('/Subtype /Image', $writtenBytes);
            self::assertStringContainsString('/Filter /DCTDecode', $writtenBytes);
            self::assertStringContainsString('/Im1 Do', $writtenBytes);
            self::assertStringContainsString('/Filter /FlateDecode', $writtenBytes);
            self::assertStringContainsString('/Im2 Do', $writtenBytes);
            self::assertStringEndsWith('%%EOF', $writtenBytes);
        } finally {
            @unlink($path);
        }
    }
}
