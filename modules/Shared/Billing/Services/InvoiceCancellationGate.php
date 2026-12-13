<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Contracts\InvoiceCancellationCheck;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Whether any test on a bill has been taken, so it may no longer be cancelled (Order Cancel), or its lines of that
 * test type may not (Exam Cancel). Each test type on the bill is asked through its module's `InvoiceCancellationCheck`; a test type without one through
 * `NoTestTakenPlaceholder`.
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
     * The test types with a test already taken: among `$testTypes` when given, else among the bill's active lines
     * (`items` loaded).
     *
     * @param  list<TestType>|null  $testTypes
     * @return list<TestType>
     */
    public function takenTestTypes(Billing $billing, ?array $testTypes = null): array
    {
        return array_values(array_filter(
            $testTypes ?? $billing->testTypes(),
            fn (TestType $testType): bool => ! $this->allows($billing->id, $testType),
        ));
    }

    private function allows(int $billingId, TestType $testType): bool
    {
        foreach ($this->checks as $check) {
            if ($check->testType() === $testType) {
                return $check->allowsCancel($billingId);
            }
        }

        return $this->placeholder->allowsCancel($billingId, $testType);
    }
}
