<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use LogicException;

final class ObjectRegistry
{
    /** @var array<int, string> */
    private array $objects = [];

    public function reserve(): int
    {
        $objectId = count($this->objects) + 1;
        $this->objects[$objectId] = '';

        return $objectId;
    }

    public function assign(int $objectId, string $body): void
    {
        if (!array_key_exists($objectId, $this->objects)) {
            throw new LogicException(sprintf('PDF object %d was not reserved.', $objectId));
        }

        $this->objects[$objectId] = $body;
    }

    public function add(string $body): int
    {
        $objectId = $this->reserve();
        $this->assign($objectId, $body);

        return $objectId;
    }

    /**
     * @return array<int, string>
     */
    public function all(): array
    {
        return $this->objects;
    }

    public function count(): int
    {
        return count($this->objects);
    }
}
