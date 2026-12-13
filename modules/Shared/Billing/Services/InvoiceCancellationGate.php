<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Contracts\InvoiceCancellationCheck;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Whether any test on a bill has been taken, so it may no longer be cancelled (Order Cancel). Each test type on the
 * bill is asked through its module's `InvoiceCancellationCheck`; a test type without one through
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
        foreach ($billing->testTypes() as $testType) {
            if (! $this->allows($billing->id, $testType)) {
                return $testType;
            }
        }

        return null;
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
