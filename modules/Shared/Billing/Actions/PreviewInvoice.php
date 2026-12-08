<?php

namespace Modules\Shared\Billing\Actions;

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

    public function handle(Billing $billing, bool $customerCopyOnly = false): PdfDocument
    {
        return $this->builder->build($billing, isPreview: true, customerCopyOnly: $customerCopyOnly);
    }
}
