<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Defines the first and continuation regions for document-level mixed-content flow.
 */
final readonly class ContentFlowPlan
{
    private function __construct(
        private FlowRegion $firstRegion,
        private FlowRegion $continuationRegion
    ) {}

    public static function withRegions(FlowRegion $first, FlowRegion $continuation): self
    {
        return new self($first, $continuation);
    }

    public function firstRegion(): FlowRegion
    {
        return $this->firstRegion;
    }

    public function continuationRegion(): FlowRegion
    {
        return $this->continuationRegion;
    }
}
