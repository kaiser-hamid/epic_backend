<?php

namespace Modules\Lab\Data;

use Modules\Lab\Models\LabSample;
use Modules\Shared\Billing\Data\InvoiceSummary;
use Modules\Shared\Patient\Data\PatientSummary;

/**
 * A tube on the Not Collected or Collected list, with its bill and patient.
 */
final readonly class LabSampleRow
{
    public function __construct(
        public LabSample $sample,
        public ?InvoiceSummary $invoice,
        public ?PatientSummary $patient,
        public bool $isUrgent,
    ) {}
}
