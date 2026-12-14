<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\RectangleStyle;
use PHPUnit\Framework\TestCase;

final class VectorDrawingTest extends TestCase
{
    public function testLineCommandsAreSerializedCorrectly(): void
    {
        $document = new Document();
        $document->addPage()->drawLine(10, 20, 30, 40);

        $output = $document->output();

        self::assertStringContainsString("q\n1 w\n10 20 m\n30 40 l\nS\nQ", $output);
    }

    public function testRectangleCommandsAndStrokeWidthAreSerializedCorrectly(): void
    {
        $document = new Document();
        $document->addPage()->drawRect(15, 25, 100, 40, 2.5);

        $output = $document->output();

        self::assertStringContainsString("q\n2.5 w\n15 25 100 40 re\nS\nQ", $output);
    }

    public function testLineStrokeColorIsSerializedCorrectly(): void
    {
        $document = new Document();
        $document->addPage()->drawLine(10, 20, 30, 40, 1.0, LineStyle::withColor(Color::rgb(0, 128, 255)));

        $output = $document->output();

        self::assertStringContainsString("q\n1 w\n0 0.5 1 RG\n10 20 m\n30 40 l\nS\nQ", $output);
    }

    public function testRectangleStrokeColorIsSerializedCorrectly(): void
    {
        $document = new Document();
        $document->addPage()->drawRect(15, 25, 100, 40, 2.5, RectangleStyle::stroke(Color::rgb(255, 0, 0)));

        $output = $document->output();

        self::assertStringContainsString("q\n2.5 w\n1 0 0 RG\n15 25 100 40 re\nS\nQ", $output);
    }

    public function testRectangleFillIsSerializedCorrectly(): void
    {
        $document = new Document();
        $document->addPage()->drawRect(15, 25, 100, 40, 2.5, RectangleStyle::fill(Color::rgb(255, 255, 0)));

        $output = $document->output();

        self::assertStringContainsString("q\n1 1 0 rg\n15 25 100 40 re\nf\nQ", $output);
    }

    public function testRectangleStrokeAndFillAreSerializedCorrectly(): void
    {
        $document = new Document();
        $document->addPage()->drawRect(
            15,
            25,
            100,
            40,
            2.5,
            RectangleStyle::strokeAndFill(Color::rgb(255, 255, 0), Color::rgb(0, 0, 255))
        );

        $output = $document->output();

        self::assertStringContainsString("q\n2.5 w\n0 0 1 RG\n1 1 0 rg\n15 25 100 40 re\nB\nQ", $output);
    }

    public function testMultipleDrawingCommandsCanCoexistWithTextAndOrderingIsPreserved(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Before', 50, 780);
        $page->drawLine(50, 770, 150, 770, 1.5);
        $page->drawRect(50, 700, 120, 40, 2.0);
        $page->drawText('After', 50, 680, 14);

        $output = $document->output();

        $beforePosition = strpos($output, '(Before) Tj');
        $linePosition = strpos($output, "50 770 m\n150 770 l\nS");
        $rectPosition = strpos($output, "50 700 120 40 re\nS");
        $afterPosition = strpos($output, '(After) Tj');

        self::assertNotFalse($beforePosition);
        self::assertNotFalse($linePosition);
        self::assertNotFalse($rectPosition);
        self::assertNotFalse($afterPosition);
        self::assertLessThan($linePosition, $beforePosition);
        self::assertLessThan($rectPosition, $linePosition);
        self::assertLessThan($afterPosition, $rectPosition);
    }

    public function testDrawingWorksAcrossMultiplePages(): void
    {
        $document = new Document();
        $document->addPage()->drawLine(10, 20, 30, 40);
        $document->addPage(new PageSize(300.0, 500.0))->drawRect(20, 30, 80, 60, 3.0);

        $output = $document->output();

        self::assertStringContainsString('/Count 2', $output);
        self::assertStringContainsString('/Kids [ 3 0 R 5 0 R ]', $output);
        self::assertStringContainsString('/MediaBox [0 0 300 500]', $output);
        self::assertStringContainsString("10 20 m\n30 40 l\nS", $output);
        self::assertStringContainsString("20 30 80 60 re\nS", $output);
    }

    public function testDrawRectRejectsInvalidStrokeWidth(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Stroke width must be a positive finite number in PDF points.');

        $page->drawRect(10, 10, 40, 20, 0.0);
    }

    public function testDrawRectRejectsInvalidDimensions(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Rectangle width must be a positive finite number in PDF points.');

        $page->drawRect(10, 10, 0.0, 20.0);
    }

    public function testDrawLineRejectsNonFiniteCoordinates(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('x2 coordinate must be a finite number in PDF points.');

        $page->drawLine(10, 20, NAN, 40);
    }
}
