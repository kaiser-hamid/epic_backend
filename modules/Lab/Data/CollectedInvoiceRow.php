<?php

namespace Modules\Lab\Data;

use Carbon\CarbonInterface;
use Modules\Shared\Billing\Data\InvoiceSummary;
use Modules\Shared\Patient\Data\PatientSummary;

/**
 * An invoice on a user's Collected list, with its patient and when the user last collected a tube of it.
 */
final readonly class CollectedInvoiceRow
{
    public function __construct(
        public int $orderId,
        public ?InvoiceSummary $invoice,
        public ?PatientSummary $patient,
        public CarbonInterface $collectedAt,
    ) {}
}
