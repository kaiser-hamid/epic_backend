<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Placeholder for the test types whose module isn't built yet (Imaging, Dental): it always answers that no test was
 * taken, so the bill may be cancelled. When such a module opens its own records (like Blood Bank and Lab), it tags its
 * own `InvoiceCancellationCheck` and this placeholder is no longer asked for that test type.
 */
final class NoTestTakenPlaceholder
{
    /**
     * @return list<int>
     */
    public function takenItemIds(int $billingId, TestType $testType): array
    {
        return [];
    }
}
