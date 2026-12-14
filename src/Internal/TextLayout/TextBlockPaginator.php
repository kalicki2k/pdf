<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\TextLayout;

final class TextBlockPaginator
{
    public function paginate(TextBlockLayout $layout, float $maxContentHeight): TextBlockFragment
    {
        if ($layout->lines() === []) {
            return new TextBlockFragment([], [], $layout->lineHeight());
        }

        if ($maxContentHeight <= 0.0) {
            return new TextBlockFragment([], $layout->lines(), $layout->lineHeight());
        }

        $maxLines = (int) floor(($maxContentHeight + 0.0001) / $layout->lineHeight());

        if ($maxLines <= 0) {
            return new TextBlockFragment([], $layout->lines(), $layout->lineHeight());
        }

        return new TextBlockFragment(
            array_slice($layout->lines(), 0, $maxLines),
            array_slice($layout->lines(), $maxLines),
            $layout->lineHeight()
        );
    }
}
