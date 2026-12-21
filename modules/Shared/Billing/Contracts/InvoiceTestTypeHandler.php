<?php

namespace Modules\Shared\Billing\Contracts;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\IssuedInvoice;
use Modules\Shared\TestCatalog\Enums\TestType;
use Spatie\LaravelData\Data;

/**
 * Lets the module that owns a test type open its own record from a saved bill (a Blood Bank process item opens a
 * Blood Bank case), so Shared billing never depends on that module. A bill may mix test types; each handler is
 * called only when the bill has at least one `process` line of its test type, and receives all of that test type's
 * lines (its `charge` lines go with the record). A bill with only `charge` lines of the test type calls nothing.
 * A module tags its implementation with `TAG` in its service provider; at most one handler per test type, though one
 * handler may take several (Lab takes Lab and Outsourcing, both collected on the Lab Copy). Its record is opened only
 * with a new bill, so Exam Add refuses its test types' record items, unless the handler also implements
 * `InvoiceLinesChangeHandler`.
 *
 * Both methods run inside the bill's transaction: anything thrown rolls the bill back.
 */
interface InvoiceTestTypeHandler
{
    public const string TAG = 'billing.invoice_test_type_handlers';

    /**
     * @return list<TestType>
     */
    public function testTypes(): array;

    /**
     * Validates the module's own fields sent with the bill (`test_type_details`), before anything is saved; null when
     * its test types take none (a bill of only those refuses filled details). Error keys are relative to
     * `test_type_details`.
     *
     * @param  array<string, mixed>|null  $details
     *
     * @throws ValidationException
     */
    public function validateDetails(?array $details): ?Data;

    /**
     * Called once, right after the bill is saved, with what `validateDetails()` returned.
     */
    public function issued(User $actor, IssuedInvoice $invoice, ?Data $details): void;
}
