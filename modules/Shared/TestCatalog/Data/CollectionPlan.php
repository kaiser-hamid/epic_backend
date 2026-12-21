<?php

namespace Modules\Shared\TestCatalog\Data;

/**
 * How a bill's exams are collected (`CollectionPlanner`): how many needles, and the tubes with the exams in each.
 * Billing charges its needles and containers; Lab labels its tubes, so the tubes billed are the tubes labelled.
 */
final readonly class CollectionPlan
{
    /**
     * @param  list<PlannedTube>  $tubes  in bill order
     */
    public function __construct(
        public int $needles,
        public array $tubes,
    ) {}

    /**
     * How many of each container the tubes use, in the order they first appear; tubes without a container are left
     * out.
     *
     * @return array<int, int> container item id => quantity
     */
    public function containerQuantities(): array
    {
        $quantities = [];

        foreach ($this->tubes as $tube) {
            if ($tube->containerItemId !== null) {
                $quantities[$tube->containerItemId] = ($quantities[$tube->containerItemId] ?? 0) + 1;
            }
        }

        return $quantities;
    }
}
