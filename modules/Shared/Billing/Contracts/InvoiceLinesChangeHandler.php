<?php

namespace Modules\Shared\Billing\Contracts;

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\IssuedInvoice;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Lets a module whose record follows its bill line by line (Lab: a test per exam, a tube per sample) keep that record in
 * step when lines are added to or taken off an issued bill. A test type handler (`InvoiceTestTypeHandler`) that also
 * implements this is not refused by Exam Add, unlike one that opens its record only with a new bill (Blood Bank).
 *
 * A module tags its implementation with `LINES_CHANGE_TAG` (not `TAG`, which a class implementing both contracts
 * would inherit twice) in its service provider. Both methods run inside the bill's transaction
 * and receive only the lines of the handler's test types (and nothing when there are none): anything thrown rolls the
 * change back.
 */
interface InvoiceLinesChangeHandler
{
    public const string LINES_CHANGE_TAG = 'billing.invoice_lines_change_handlers';

    /**
     * @return list<TestType>
     */
    public function testTypes(): array;

    /**
     * Exam Add: `$invoice->lines` are the lines just added.
     */
    public function added(User $actor, IssuedInvoice $invoice): void;

    /**
     * Exam Cancel (some lines) or Order Cancel (every active line): the bill lines taken off. Refuses with
     * `InvoiceTestTaken` when one of them was taken meanwhile.
     *
     * @param  list<int>  $billingItemIds
     */
    public function cancelled(User $actor, int $billingId, array $billingItemIds): void;
}
