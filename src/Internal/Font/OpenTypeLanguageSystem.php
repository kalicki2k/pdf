<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

/**
 * The language system of a GSUB or GPOS table through which a text gets its features: that of the script the text
 * is written in, for the language it is in. It names the lookups that its features apply and the feature that it
 * requires.
 */
final class OpenTypeLanguageSystem
{
    /** @var array<string, list<int>> */
    private array $lookupsByFeature = [];

    /** @var null|array{tag:string, lookups:list<int>} */
    private ?array $requiredFeature = null;

    private bool $requiredFeatureRead = false;

    public function __construct(
        private readonly OpenTypeLayoutTable $table,
        private readonly ?int $offset
    ) {}

    /**
     * The lookups of a feature as the language system lists them, in its order. A feature it does not list has none.
     *
     * @return list<int>
     */
    public function lookupsOfFeature(string $feature): array
    {
        if (isset($this->lookupsByFeature[$feature])) {
            return $this->lookupsByFeature[$feature];
        }

        $lookups = [];
        $offset = $this->offset;

        if ($offset !== null) {
            $reader = $this->table->reader();
            $count = $reader->uint16($offset + 4);

            $reader->assertRoom($offset + 6, $count * 2);

            for ($position = 0; $position < $count; $position++) {
                $featureIndex = $reader->uint16($offset + 6 + ($position * 2));

                if ($this->table->featureTag($featureIndex) === $feature) {
                    array_push($lookups, ...$this->table->lookupsOfFeatureIndex($featureIndex));
                }
            }
        }

        return $this->lookupsByFeature[$feature] = $lookups;
    }

    /**
     * The feature that the language system requires, which a layout applies before all other features, with its
     * tag and its lookups; null when there is none.
     *
     * @return null|array{tag:string, lookups:list<int>}
     */
    public function requiredFeature(): ?array
    {
        if ($this->requiredFeatureRead) {
            return $this->requiredFeature;
        }

        $this->requiredFeatureRead = true;
        $offset = $this->offset;

        if ($offset === null) {
            return null;
        }

        $reader = $this->table->reader();
        $featureIndex = $reader->uint16($offset + 2);
        $tag = $this->table->featureTag($featureIndex);

        if ($tag !== null) {
            $this->requiredFeature = ['tag' => $tag, 'lookups' => $this->table->lookupsOfFeatureIndex($featureIndex)];
        }

        return $this->requiredFeature;
    }
}
