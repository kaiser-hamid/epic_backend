<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Placeholder for the test types whose module isn't built yet (Pathology, Imaging, Dental, Outsourcing): it always
 * answers that no test was taken, so the bill may be cancelled. When such a module opens its own cases (like Blood
 * Bank), it tags its own `InvoiceCancellationCheck` and this placeholder is no longer asked for that test type.
 */
final class NoTestTakenPlaceholder
{
    public function allowsCancel(int $billingId, TestType $testType): bool
    {
        return true;
    }
}
