<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TextLayout;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\Text\TextRun;
use Kalle\Pdf\TextAlignment;

final class TextBlockLayouter
{
    public function __construct(
        private readonly TextMeasurer $textMeasurer
    ) {}

    /**
     * @throws UnsupportedTextException
     */
    public function layout(
        string $text,
        float $width,
        FontReference $font,
        float $fontSize,
        float $lineHeight,
        TextAlignment $alignment,
        float $characterSpacing = 0.0
    ): TextBlockLayout {
        if ($text === '') {
            return new TextBlockLayout([], $lineHeight);
        }

        $lines = [];
        $normalizedText = str_replace(["\r\n", "\r"], "\n", $text);

        foreach (explode("\n", $normalizedText) as $paragraph) {
            array_push($lines, ...$this->wrapParagraph($paragraph, $width, $font, $fontSize, $characterSpacing));
        }

        $alignedLines = array_map(
            fn (TextBlockLine $line): TextBlockLine => new TextBlockLine(
                $line->text(),
                $line->width(),
                $this->lineOffset($line, $width, $alignment)
            ),
            $lines
        );

        return new TextBlockLayout($alignedLines, $lineHeight);
    }

    /**
     * @return list<TextBlockLine>
     */
    private function wrapParagraph(string $paragraph, float $width, FontReference $font, float $fontSize, float $characterSpacing): array
    {
        if (trim($paragraph, " \t") === '') {
            return [new TextBlockLine('', 0.0, 0.0)];
        }

        $tokens = preg_split('/[ \t]+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false || $tokens === []) {
            return [new TextBlockLine('', 0.0, 0.0)];
        }

        $spaceWidth = $this->measure(' ', $font, $fontSize, $characterSpacing);
        $lines = [];
        $currentText = '';
        $currentWidth = 0.0;

        foreach ($tokens as $token) {
            $tokenWidth = $this->measure($token, $font, $fontSize, $characterSpacing);

            if ($currentText !== '') {
                $candidateText = $currentText . ' ' . $token;
                $candidateWidth = $characterSpacing === 0.0
                    ? $currentWidth + $spaceWidth + $tokenWidth
                    : $this->measure($candidateText, $font, $fontSize, $characterSpacing);

                if ($candidateWidth <= $width) {
                    $currentText = $candidateText;
                    $currentWidth = round($candidateWidth, 4);

                    continue;
                }

                $lines[] = new TextBlockLine($currentText, $currentWidth, 0.0);
                $currentText = '';
                $currentWidth = 0.0;
            }

            $segments = $this->splitOverlongToken($token, $width, $font, $fontSize, $characterSpacing);

            foreach ($segments as $index => $segment) {
                $segmentWidth = $this->measure($segment, $font, $fontSize, $characterSpacing);

                if ($index < count($segments) - 1) {
                    $lines[] = new TextBlockLine($segment, $segmentWidth, 0.0);

                    continue;
                }

                $currentText = $segment;
                $currentWidth = $segmentWidth;
            }
        }

        if ($currentText !== '') {
            $lines[] = new TextBlockLine($currentText, $currentWidth, 0.0);
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function splitOverlongToken(string $token, float $width, FontReference $font, float $fontSize, float $characterSpacing): array
    {
        if ($this->measure($token, $font, $fontSize, $characterSpacing) <= $width) {
            return [$token];
        }

        $characters = preg_split('//u', $token, -1, PREG_SPLIT_NO_EMPTY);

        if ($characters === false || $characters === []) {
            return [$token];
        }

        $segments = [];
        $current = '';
        $currentWidth = 0.0;

        foreach ($characters as $character) {
            $characterWidth = $this->measure($character, $font, $fontSize, $characterSpacing);

            if ($current === '' && $characterWidth > $width) {
                $segments[] = $character;

                continue;
            }

            if ($current !== '') {
                $candidateWidth = $characterSpacing === 0.0
                    ? $currentWidth + $characterWidth
                    : $this->measure($current . $character, $font, $fontSize, $characterSpacing);

                if ($candidateWidth > $width) {
                    $segments[] = $current;
                    $current = $character;
                    $currentWidth = $characterWidth;

                    continue;
                }

                $current .= $character;
                $currentWidth = round($candidateWidth, 4);

                continue;
            }

            $current .= $character;
            $currentWidth = round($currentWidth + $characterWidth, 4);
        }

        if ($current !== '') {
            $segments[] = $current;
        }

        return $segments;
    }

    private function measure(string $text, FontReference $font, float $fontSize, float $characterSpacing): float
    {
        return $this->textMeasurer->measure(new TextRun($text, $font), $fontSize, $characterSpacing);
    }

    private function lineOffset(TextBlockLine $line, float $width, TextAlignment $alignment): float
    {
        if ($line->text() === '') {
            return 0.0;
        }

        return match ($alignment) {
            TextAlignment::Left => 0.0,
            TextAlignment::Center => round(($width - $line->width()) / 2, 4),
            TextAlignment::Right => round($width - $line->width(), 4),
        };
    }
}
