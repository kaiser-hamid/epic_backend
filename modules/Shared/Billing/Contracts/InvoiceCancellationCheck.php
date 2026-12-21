<?php

namespace Modules\Shared\Billing\Contracts;

use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Lets the module that owns a test type say which of a bill's lines have had their test taken (Blood Bank: all of them
 * once a case is opened from the bill; Lab: an exam whose tube is collected; later Imaging: an exam done). A bill with
 * a line taken cannot be cancelled (Order Cancel), and a taken line cannot be taken off it (Exam Cancel). Shared
 * billing never reads another module's tables.
 *
 * A module tags its implementation with `TAG` in its service provider; at most one per test type. A test type without
 * one is answered by `NoTestTakenPlaceholder` (nothing taken).
 */
interface InvoiceCancellationCheck
{
    public const string TAG = 'billing.invoice_cancellation_checks';

    /**
     * @return list<TestType>
     */
    public function testTypes(): array;

    /**
     * The bill's lines (`sh_billing_items.id`) of these test types whose test has been taken.
     *
     * @return list<int>
     */
    public function takenItemIds(int $billingId): array;
}
