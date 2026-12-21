<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Contracts\InvoiceCancellationCheck;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Which of a bill's lines have had their test taken, so the bill may no longer be cancelled (Order Cancel) and those
 * lines may not be taken off it (Exam Cancel). Each test type on the bill is asked through its module's
 * `InvoiceCancellationCheck`; a test type without one through `NoTestTakenPlaceholder`.
 */
final class InvoiceCancellationGate
{
    /**
     * @param  iterable<InvoiceCancellationCheck>  $checks
     */
    public function __construct(
        private readonly iterable $checks,
        private readonly NoTestTakenPlaceholder $placeholder,
    ) {}

    /**
     * The first test type of the bill with a test already taken, or null when none was. Needs `items` loaded.
     */
    public function takenTestType(Billing $billing): ?TestType
    {
        return $this->takenTestTypes($billing)[0] ?? null;
    }

    /**
     * The test types with a test already taken, among the bill's active lines (`items` loaded).
     *
     * @return list<TestType>
     */
    public function takenTestTypes(Billing $billing): array
    {
        $taken = $this->takenItemIds($billing);

        return array_values(array_filter(
            $billing->testTypes(),
            fn (TestType $testType): bool => $billing->activeItems()->contains(
                fn (BillingItem $item): bool => $item->test_type === $testType && in_array($item->id, $taken, true),
            ),
        ));
    }

    /**
     * The bill's active lines whose test has been taken, in line order (`items` loaded).
     *
     * @return list<int>
     */
    public function takenItemIds(Billing $billing): array
    {
        $taken = [];

        foreach ($billing->testTypes() as $testType) {
            $taken = [...$taken, ...$this->takenOf($billing->id, $testType)];
        }

        return $billing->activeItems()
            ->filter(fn (BillingItem $item): bool => in_array($item->id, $taken, true))
            ->map(fn (BillingItem $item): int => $item->id)
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private function takenOf(int $billingId, TestType $testType): array
    {
        foreach ($this->checks as $check) {
            if (in_array($testType, $check->testTypes(), true)) {
                return $check->takenItemIds($billingId);
            }
        }

        return $this->placeholder->takenItemIds($billingId, $testType);
    }
}
