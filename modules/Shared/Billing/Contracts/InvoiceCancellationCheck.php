<?php

namespace Modules\Shared\Billing\Contracts;

use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Lets the module that owns a test type say whether a bill may still be cancelled (Order Cancel): whether none of the
 * bill's tests of that type has been taken yet (Blood Bank: no case opened from the bill; later Pathology: no sample
 * collected, Imaging: no exam done). Shared billing never reads another module's tables.
 *
 * A module tags its implementation with `TAG` in its service provider; at most one per test type. A test type without
 * one is answered by `NoTestTakenPlaceholder`.
 */
interface InvoiceCancellationCheck
{
    public const string TAG = 'billing.invoice_cancellation_checks';

    public function testType(): TestType;

    /**
     * Whether none of the bill's tests of this test type has been taken, so the bill may be cancelled.
     */
    public function allowsCancel(int $billingId): bool;
}
