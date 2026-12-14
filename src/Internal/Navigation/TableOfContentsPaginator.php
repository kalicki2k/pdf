<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Navigation;

use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\TableOfContentsOptions;

final readonly class TableOfContentsPaginator
{
    public function __construct(private TableOfContentsLayouter $layouter) {}

    /**
     * @param list<TableOfContentsEntry> $entries
     *
     * @throws ValidationException
     */
    public function paginate(
        array $entries,
        FlowRegion $region,
        TableOfContentsOptions $options,
        bool $renderTitle,
        float $pageNumberColumnWidth
    ): TableOfContentsPageFragment {
        if ($entries === []) {
            throw new ValidationException('The provided table of contents continuation is already complete.');
        }

        $titleLayout = $renderTitle ? $this->layouter->layoutTitle($options->title(), $region->width(), $options) : null;
        $titleHeight = $titleLayout?->height() ?? 0.0;
        $reservedTitleHeight = $titleLayout !== null
            ? round($titleHeight + TableOfContentsLayouter::TITLE_SPACING, 4)
            : 0.0;
        $remainingHeight = round($region->height() - $reservedTitleHeight, 4);
        $rowLayouts = [];

        foreach ($entries as $entry) {
            $rowLayout = $this->layouter->layoutEntry($entry, $region->width(), $pageNumberColumnWidth, $options);

            if ($rowLayout->height() <= ($remainingHeight + 0.0001)) {
                $rowLayouts[] = $rowLayout;
                $remainingHeight = round($remainingHeight - $rowLayout->height(), 4);

                continue;
            }

            break;
        }

        if ($rowLayouts === []) {
            throw new ValidationException(
                'The table of contents region cannot fit even a single entry with the current options.'
            );
        }

        $height = round($region->height() - $remainingHeight, 4);
        $finalY = round($region->y() - $height, 4);

        return new TableOfContentsPageFragment(
            $titleLayout,
            $rowLayouts,
            $height,
            $finalY,
            array_slice($entries, count($rowLayouts))
        );
    }
}
