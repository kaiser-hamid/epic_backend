<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Services\InvoicePrintBuilder;
use Modules\Shared\Printing\Data\PdfDocument;

/**
 * The bill PDF to look at on screen. It is not a print: nothing is logged, and the header says "Preview" in place
 * of "Original Copy" / "Duplicate Copy" so a preview printed from the browser is never taken for a real copy.
 * `$customerCopyOnly` leaves out the Lab and Non-Lab Copies (the discount approver looks at the Customer Copy).
 */
final class PreviewInvoice
{
    public function __construct(private readonly InvoicePrintBuilder $builder) {}

    /**
     * @param  list<string>|null  $only  the copies to show, by key (Money Receipt's "Show Foil"); null shows them all
     *
     * @throws ValidationException when a copy is not on this bill
     */
    public function handle(Billing $billing, bool $customerCopyOnly = false, ?array $only = null): PdfDocument
    {
        $this->builder->ensureCopies($billing, $only);

        return $this->builder->build($billing, isPreview: true, customerCopyOnly: $customerCopyOnly, only: $only);
    }
}
