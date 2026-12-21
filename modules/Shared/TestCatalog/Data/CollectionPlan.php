<?php

namespace Modules\Shared\TestCatalog\Data;

/**
 * How a bill's exams are collected (`CollectionPlanner`): the needles, and the samples (one LAB No each) with the
 * exams in each. Billing charges its needles and tubes; Lab labels its samples, so the tubes billed are the tubes
 * labelled.
 */
final readonly class CollectionPlan
{
    /**
     * @param  list<PlannedNeedle>  $needles  in bill order
     * @param  list<PlannedTube>  $tubes  in bill order
     */
    public function __construct(
        public array $needles,
        public array $tubes,
    ) {}

    /**
     * How many of each needle item the plan uses, for a patient under 1 year or not, in the order they first appear.
     *
     * @return array<int, int> needle item id => quantity
     */
    public function needleQuantities(bool $forInfant): array
    {
        $quantities = [];

        foreach ($this->needles as $needle) {
            $id = $needle->itemId($forInfant);
            $quantities[$id] = ($quantities[$id] ?? 0) + 1;
        }

        return $quantities;
    }

    /**
     * How many of each tube item the plan uses, in the order they first appear; samples the patient brings (no tube
     * item) are left out.
     *
     * @return array<int, int> tube item id => quantity
     */
    public function tubeQuantities(): array
    {
        $quantities = [];

        foreach ($this->tubes as $tube) {
            if ($tube->tubeItemId !== null) {
                $quantities[$tube->tubeItemId] = ($quantities[$tube->tubeItemId] ?? 0) + 1;
            }
        }

        return $quantities;
    }
}
