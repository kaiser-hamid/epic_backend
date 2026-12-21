<?php

namespace Modules\Lab\Services;

use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Enums\LabTestStatus;
use Modules\Lab\Models\LabTest;
use Modules\Shared\Billing\Contracts\InvoiceCancellationCheck;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Order Cancel and Exam Cancel ask Lab which of a bill's lines were taken: the exams whose tube is collected.
 */
final class LabCancellationCheck implements InvoiceCancellationCheck
{
    public function testTypes(): array
    {
        return [TestType::Lab, TestType::Outsourcing];
    }

    public function takenItemIds(int $billingId): array
    {
        return LabTest::query()
            ->join('lab_orders', 'lab_orders.id', '=', 'lab_tests.lab_order_id')
            ->join('lab_samples', 'lab_samples.id', '=', 'lab_tests.lab_sample_id')
            ->where('lab_orders.billing_id', $billingId)
            ->where('lab_tests.status', LabTestStatus::Active)
            ->where('lab_samples.status', LabSampleStatus::Collected)
            ->distinct()
            ->orderBy('lab_tests.billing_item_id')
            ->pluck('lab_tests.billing_item_id')
            ->all();
    }
}
