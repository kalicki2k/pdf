<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\PageSize;
use PHPUnit\Framework\TestCase;

final class DocumentMetadataOutputTest extends TestCase
{
    public function testOutputSerializesMetadataForMixedMultiPageDocument(): void
    {
        $document = (new Document())
            ->setTitle('Catalog \\ (alpha)')
            ->setAuthor('kalle/pdf')
            ->setSubject('Metadata + content')
            ->setKeywords('pdf,metadata,image');

        $firstPage = $document->addPage();
        $firstPage->drawText('Metadata demo', 50, 780, 16);
        $firstPage->drawLine(50, 768, 220, 768, 1.5);
        $firstPage->drawRect(50, 680, 140, 50, 2.0);
        $firstPage->drawImage(__DIR__ . '/../Fixtures/images/sample.jpg', 50, 560, 120, 60);

        $secondPage = $document->addPage(new PageSize(300.0, 500.0));
        $secondPage->drawText('Second page', 40, 460, 14);
        $secondPage->drawImage(__DIR__ . '/../Fixtures/images/sample_rgb.png', 40, 320, 120, 60);
        $secondPage->drawLine(40, 300, 220, 300, 2.5);

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertSame(1, preg_match_all('/\\/Info \\d+ 0 R/', $output, $matches));
        self::assertStringContainsString('/Title (Catalog \\\\ \\(alpha\\))', $output);
        self::assertStringContainsString('/Author (kalle/pdf)', $output);
        self::assertStringContainsString('/Subject (Metadata + content)', $output);
        self::assertStringContainsString('/Keywords (pdf,metadata,image)', $output);
        self::assertStringContainsString('/Count 2', $output);
        self::assertStringContainsString('(Metadata demo) Tj', $output);
        self::assertStringContainsString("50 768 m\n220 768 l\nS", $output);
        self::assertStringContainsString("50 680 140 50 re\nS", $output);
        self::assertStringContainsString('/Subtype /Image', $output);
        self::assertStringContainsString('/Im1 Do', $output);
        self::assertStringContainsString('/Im2 Do', $output);
    }
}
