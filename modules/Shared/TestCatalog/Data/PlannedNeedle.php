<?php

namespace Modules\Shared\TestCatalog\Data;

/**
 * One needle a bill's exams are drawn with: the adult and child needle items its exams list (either may be missing).
 * A patient under 1 year gets the child one when listed, anyone else the adult one when listed, else the other.
 */
final readonly class PlannedNeedle
{
    public function __construct(
        public ?int $adultItemId,
        public ?int $childItemId,
    ) {}

    public function itemId(bool $forInfant): int
    {
        /** @var int */
        return $forInfant ? ($this->childItemId ?? $this->adultItemId) : ($this->adultItemId ?? $this->childItemId);
    }
}
