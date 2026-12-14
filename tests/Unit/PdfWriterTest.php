<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Internal\Document\DocumentDefinitionBuilder;
use Kalle\Pdf\Internal\Writer\PdfWriter;
use PHPUnit\Framework\TestCase;

final class PdfWriterTest extends TestCase
{
    public function testWriterRendersFromDocumentDefinitionSnapshotInsteadOfMutablePublicObjects(): void
    {
        $document = (new Document())->setTitle('Snapshot Title');
        $page = $document->addPage();
        $page->drawText('Before', 50, 780);

        $definition = (new DocumentDefinitionBuilder())->build($document);

        $page->drawText('After', 50, 760);
        $document->addPage();
        $document->setSubject('Late mutation');

        $output = (new PdfWriter())->write($definition);

        self::assertStringContainsString('/Title (Snapshot Title)', $output);
        self::assertStringNotContainsString('/Subject (Late mutation)', $output);
        self::assertStringContainsString('/Count 1', $output);
        self::assertSame(1, preg_match_all('/\/Type \/Page\b/', $output, $matches));
        self::assertStringContainsString('(Before) Tj', $output);
        self::assertStringNotContainsString('(After) Tj', $output);
    }
}
