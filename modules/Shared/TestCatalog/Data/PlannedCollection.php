<?php

namespace Modules\Shared\TestCatalog\Data;

use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * One exam collected into a planned tube: the bill line it comes from (`lineIndex`, its position in the planned
 * lines), the exam billed on that line (`billedItem`) and the exam collected (`part`: the billed exam itself, or one
 * of its sample collections when it is a panel).
 */
final readonly class PlannedCollection
{
    public function __construct(
        public int $lineIndex,
        public TestItem $billedItem,
        public TestItem $part,
    ) {}
}
